<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Enums\AiConversationChannel;
use App\Enums\AiConversationStatus;
use App\Exceptions\OpenRouterException;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\StoreAiMessageRequest;
use App\Http\Requests\App\UpdateAiInstructionsRequest;
use App\Http\Resources\AiConversationResource;
use App\Models\AiConversation;
use App\Models\User;
use App\Services\Ai\AiReceptionistService;
use App\Services\Ai\AiTimeline;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * AI receptionist chat simulator. Conversations resolve through the hotel scope, so a
 * conversation of another hotel is a 404.
 */
class AiReceptionistController extends Controller
{
    public function index(Request $request): Response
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
            'isConfigured' => ! empty(config('services.openrouter.api_key')),
        ]);
    }

    public function storeConversation(): RedirectResponse
    {
        $conversation = AiConversation::create([
            'channel' => AiConversationChannel::Simulator,
            'guest_name' => __('ai.test_guest_name'),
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
            $receptionist->reply($conversation, $request->string('message')->toString());
        } catch (OpenRouterException $exception) {
            return $redirect->with('error', $exception->getMessage());
        }

        return $redirect;
    }

    public function close(AiConversation $conversation): RedirectResponse
    {
        $conversation->update(['status' => AiConversationStatus::Closed]);

        return redirect()
            ->route('app.ai-receptionist.index', ['conversation' => $conversation->id])
            ->with('success', __('ai.conversation_closed'));
    }

    public function updateInstructions(UpdateAiInstructionsRequest $request): RedirectResponse
    {
        $request->user()->hotel->update(['ai_instructions' => $request->validated('ai_instructions')]);

        return back(fallback: route('app.ai-receptionist.index'))
            ->with('success', __('ai.instructions_updated'));
    }
}
