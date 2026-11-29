<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\AiConversationChannel;
use App\Enums\AiConversationStatus;
use App\Enums\Permission;
use App\Exceptions\OpenRouterException;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreAiMessageRequest;
use App\Http\Requests\App\StoreAssistantQuestionRequest;
use App\Http\Requests\App\UpdateAiInstructionsRequest;
use App\Http\Requests\App\UpdateWhatsAppSettingsRequest;
use App\Http\Resources\AiConversationResource;
use App\Models\AiConversation;
use App\Models\User;
use App\Services\Ai\AiReceptionistService;
use App\Services\Ai\AiTimeline;
use App\Services\Ai\OpenRouterClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            $receptionist->reply($conversation, $request->string('message')->toString(), user: $request->user());
        } catch (OpenRouterException $exception) {
            return $redirect->with('error', $exception->getMessage());
        }

        return $redirect;
    }

    /**
     * Ask the assistant from the dashboard. It continues the hotel's active conversation or starts one,
     * so the user never leaves the dashboard.
     */
    public function ask(StoreAssistantQuestionRequest $request, AiReceptionistService $assistant): RedirectResponse
    {
        $conversation = AiConversation::query()->activeAssistant()->first()
            ?? AiConversation::create([
                'channel' => AiConversationChannel::Simulator,
                'last_message_at' => now(),
            ]);

        try {
            $assistant->reply($conversation, $request->string('message')->toString(), user: $request->user());
        } catch (OpenRouterException $exception) {
            // Do not leave an empty conversation behind when nothing could be answered.
            if ($conversation->wasRecentlyCreated && ! $conversation->messages()->exists()) {
                $conversation->delete();
            }

            return redirect()->route('app.dashboard')->with('error', $exception->getMessage());
        }

        return redirect()->route('app.dashboard');
    }

    /**
     * Start a new consultation from the dashboard: the active ones are closed and stay in the history.
     */
    public function resetAssistant(): RedirectResponse
    {
        AiConversation::query()
            ->where('channel', AiConversationChannel::Simulator)
            ->where('status', AiConversationStatus::Active)
            ->update(['status' => AiConversationStatus::Closed]);

        return redirect()->route('app.dashboard')->with('success', __('ai.assistant_reset'));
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

    public function updateInstructions(UpdateAiInstructionsRequest $request): RedirectResponse
    {
        $request->user()->hotel->update(['ai_instructions' => $request->validated('ai_instructions')]);

        return back(fallback: route('app.ai-receptionist.index'))
            ->with('success', __('ai.instructions_updated'));
    }
}
