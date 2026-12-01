<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\AiConversationChannel;
use App\Enums\AiConversationStatus;
use App\Enums\Permission;
use App\Exceptions\OpenRouterException;
use App\Exceptions\TelegramException;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreAiMessageRequest;
use App\Http\Requests\App\StoreWidgetMessageRequest;
use App\Http\Requests\App\UpdateAiInstructionsRequest;
use App\Http\Requests\App\UpdateTelegramSettingsRequest;
use App\Http\Requests\App\UpdateWhatsAppSettingsRequest;
use App\Http\Resources\AiConversationResource;
use App\Models\AiConversation;
use App\Models\User;
use App\Services\Ai\AiAssistantPanel;
use App\Services\Ai\AiReceptionistService;
use App\Services\Ai\AiTimeline;
use App\Services\Ai\OpenRouterClient;
use App\Services\Telegram\TelegramBotClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The AI assistant of the hotel team (and the guests' WhatsApp chats). Conversations resolve through the
 * hotel scope, so a conversation of another hotel is a 404.
 */
class AiReceptionistController extends Controller
{
    public function index(Request $request, OpenRouterClient $client): Response
    {
        /** @var User $user */
        $user = $request->user();

        $conversations = AiConversation::query()
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $requestedId = $request->integer('conversation');
        $selected = $conversations->firstWhere('id', $requestedId)
            ?? ($requestedId > 0 ? AiConversation::query()->find($requestedId) : null)
            ?? $conversations->first();

        return Inertia::render('App/AiReceptionist/Index', [
            'conversations' => AiConversationResource::collection($conversations)->resolve($request),
            'selected' => $selected === null ? null : (new AiConversationResource($selected))->resolve($request),
            'timeline' => $selected === null ? [] : AiTimeline::build($selected->messages()->orderBy('id')->get()),
            'aiInstructions' => $user->hotel->ai_instructions,
            // Only who can change the settings gets the connection data, and never the token itself.
            'whatsapp' => $user->can(Permission::ManageSettings->value) ? [
                'enabled' => $user->hotel->whatsapp_enabled,
                'phone_number_id' => $user->hotel->whatsapp_phone_number_id,
                'has_whatsapp_token' => filled($user->hotel->whatsapp_access_token),
                'webhook_url' => route('webhooks.whatsapp.receive'),
                'is_server_ready' => filled(config('services.whatsapp.verify_token')),
            ] : null,
            'telegram' => $user->can(Permission::ManageSettings->value) ? [
                'enabled' => $user->hotel->telegram_enabled,
                'has_telegram_token' => filled($user->hotel->telegram_bot_token),
                'webhook_url' => route('webhooks.telegram.receive', $user->hotel),
            ] : null,
            'isConfigured' => $client->isConfigured(),
        ]);
    }

    public function storeConversation(): RedirectResponse
    {
        $conversation = AiConversation::create([
            'channel' => AiConversationChannel::Simulator,
            'last_message_at' => now(),
        ]);

        return redirect()
            ->route('app.ai-receptionist.index', ['conversation' => $conversation->id])
            ->with('success', __('ai.conversation_created'));
    }

    public function storeMessage(StoreAiMessageRequest $request, AiConversation $conversation, AiReceptionistService $receptionist): RedirectResponse
    {
        $redirect = redirect()->route('app.ai-receptionist.index', ['conversation' => $conversation->id]);

        try {
            $receptionist->reply($conversation, $request->string('message')->toString(), user: $request->user(), canNavigate: false);
        } catch (OpenRouterException $exception) {
            return $redirect->with('error', $exception->getMessage());
        }

        return $redirect;
    }

    /**
     * The floating assistant, loaded when the user opens it: its connection and the active conversation.
     * It answers JSON so chatting never reloads the page behind it.
     */
    public function widgetShow(Request $request, AiAssistantPanel $panel): JsonResponse
    {
        return response()->json($panel->state($request));
    }

    /**
     * Start a new consultation from the floating assistant: the active ones are closed and stay in the history.
     */
    public function widgetStoreConversation(Request $request, AiAssistantPanel $panel): JsonResponse
    {
        AiConversation::query()
            ->where('channel', AiConversationChannel::Simulator)
            ->where('status', AiConversationStatus::Active)
            ->update(['status' => AiConversationStatus::Closed]);

        $conversation = AiConversation::create([
            'channel' => AiConversationChannel::Simulator,
            'last_message_at' => now(),
        ]);

        return response()->json($panel->state($request, $conversation), 201);
    }

    /**
     * A message to the floating assistant. It continues the given conversation (or the hotel's active one) and
     * starts one when there is none. `client_actions` are the instructions its tools gave the browser (e.g. open a section).
     * When the AI cannot answer, the reply carries the error and nothing is left behind.
     */
    public function widgetStoreMessage(StoreWidgetMessageRequest $request, AiReceptionistService $assistant, AiAssistantPanel $panel): JsonResponse
    {
        $conversation = $this->widgetConversation($request);

        try {
            $reply = $assistant->reply($conversation, $request->string('content')->toString(), user: $request->user());
        } catch (OpenRouterException $exception) {
            // Do not leave an empty conversation behind when nothing could be answered.
            if ($conversation->wasRecentlyCreated && ! $conversation->messages()->exists()) {
                $conversation->delete();
                $conversation = null;
            }

            return response()->json([...$panel->state($request, $conversation, $exception->getMessage()), 'client_actions' => []]);
        }

        return response()->json([...$panel->state($request, $conversation), 'client_actions' => $reply->clientActions]);
    }

    /**
     * The conversation a widget message belongs to. An id of another hotel is a 404.
     */
    private function widgetConversation(StoreWidgetMessageRequest $request): AiConversation
    {
        if ($request->filled('conversation_id')) {
            $conversation = AiConversation::query()->findOrFail($request->integer('conversation_id'));

            if ($conversation->channel !== AiConversationChannel::Simulator || ! $conversation->status->acceptsMessages()) {
                throw ValidationException::withMessages(['content' => __('ai.conversation_not_active')]);
            }

            return $conversation;
        }

        return AiConversation::query()->activeAssistant()->first()
            ?? AiConversation::create([
                'channel' => AiConversationChannel::Simulator,
                'last_message_at' => now(),
            ]);
    }

    public function close(AiConversation $conversation): RedirectResponse
    {
        $conversation->update(['status' => AiConversationStatus::Closed]);

        return redirect()
            ->route('app.ai-receptionist.index', ['conversation' => $conversation->id])
            ->with('success', __('ai.conversation_closed'));
    }

    /**
     * Give the conversation back to the AI after a person handled it.
     */
    public function resume(AiConversation $conversation): RedirectResponse
    {
        $redirect = redirect()->route('app.ai-receptionist.index', ['conversation' => $conversation->id]);

        if ($conversation->status !== AiConversationStatus::HandedOff) {
            return $redirect->with('error', __('whatsapp.conversation_not_handed_off'));
        }

        $conversation->update(['status' => AiConversationStatus::Active]);

        return $redirect->with('success', __('whatsapp.conversation_resumed'));
    }

    /**
     * Connect or disconnect the hotel's WhatsApp number. The token is only replaced when a new one is typed.
     */
    public function updateWhatsApp(UpdateWhatsAppSettingsRequest $request): RedirectResponse
    {
        $data = [
            'whatsapp_enabled' => $request->boolean('whatsapp_enabled'),
            'whatsapp_phone_number_id' => $request->filled('whatsapp_phone_number_id')
                ? $request->string('whatsapp_phone_number_id')->toString()
                : null,
        ];

        if ($request->filled('whatsapp_access_token')) {
            $data['whatsapp_access_token'] = $request->string('whatsapp_access_token')->toString();
        }

        $request->user()->hotel->update($data);

        return back(fallback: route('app.ai-receptionist.index'))
            ->with('success', __('whatsapp.settings_updated'));
    }

    /**
     * Turn the hotel's Telegram bot on or off. The token is only replaced when a new one is typed, and the secret
     * Telegram sends with every update is created the first time. Turning the bot off also disconnects its webhook.
     */
    public function updateTelegram(UpdateTelegramSettingsRequest $request, TelegramBotClient $telegram): RedirectResponse
    {
        $hotel = $request->user()->hotel;
        $wasEnabled = $hotel->telegram_enabled;

        $hotel->telegram_enabled = $request->boolean('telegram_enabled');

        if ($request->filled('telegram_bot_token')) {
            $hotel->telegram_bot_token = $request->string('telegram_bot_token')->toString();
        }

        if (blank($hotel->telegram_webhook_secret)) {
            $hotel->telegram_webhook_secret = Str::random(32);
        }

        $hotel->save();

        if ($wasEnabled && ! $hotel->telegram_enabled && filled($hotel->telegram_bot_token)) {
            try {
                $telegram->deleteWebhook($hotel->telegram_bot_token);
            } catch (TelegramException $exception) {
                // The bot is already off on our side: Telegram's updates are answered with a 403 from now on.
                report($exception);
            }
        }

        return back(fallback: route('app.ai-receptionist.index'))
            ->with('success', __('telegram.settings_updated'));
    }

    /**
     * Register the hotel's webhook URL and secret in Telegram, so the bot starts sending its messages here.
     */
    public function syncTelegramWebhook(Request $request, TelegramBotClient $telegram): RedirectResponse
    {
        $hotel = $request->user()->hotel;
        $redirect = back(fallback: route('app.ai-receptionist.index'));

        if (blank($hotel->telegram_bot_token)) {
            return $redirect->with('error', __('telegram.sync_needs_token'));
        }

        if (! $hotel->telegram_enabled) {
            return $redirect->with('error', __('telegram.sync_needs_enabled'));
        }

        if (blank($hotel->telegram_webhook_secret)) {
            $hotel->forceFill(['telegram_webhook_secret' => Str::random(32)])->save();
        }

        try {
            $telegram->setWebhook(
                $hotel->telegram_bot_token,
                route('webhooks.telegram.receive', $hotel),
                $hotel->telegram_webhook_secret,
            );
        } catch (TelegramException $exception) {
            report($exception);

            return $redirect->with('error', filled($exception->description())
                ? __('telegram.sync_failed_detail', ['detail' => $exception->description()])
                : __('telegram.sync_failed'));
        }

        return $redirect->with('success', __('telegram.sync_success'));
    }

    public function updateInstructions(UpdateAiInstructionsRequest $request): RedirectResponse
    {
        $request->user()->hotel->update(['ai_instructions' => $request->validated('ai_instructions')]);

        return back(fallback: route('app.ai-receptionist.index'))
            ->with('success', __('ai.instructions_updated'));
    }
}
