<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Agent\RecordAgentUsage;
use App\Ai\Agents\GaragemAssistant;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Responses\Data\FinishReason;
use Throwable;

class ChatController extends Controller
{
    /** @return Builder<Conversation> */
    private function owned(Request $request): Builder
    {
        return Conversation::query()->where('participant_type', $request->user()->getMorphClass())->where('participant_id', $request->user()->id);
    }

    public function index(Request $request): JsonResponse
    {
        $conversations = $this->owned($request)
            ->select(['id', 'title', 'updated_at'])
            ->withMax('messages as last_message_at', 'created_at')
            ->orderByDesc('last_message_at')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->simplePaginate(30);

        return response()->json($conversations);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $conversation = $this->owned($request)->findOrFail($id);

        return response()->json($conversation->messages()->orderByDesc('id')->simplePaginate(10, ['id', 'role', 'content']));
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['title' => 'required|string|max:70']);
        $conversation = $this->owned($request)->findOrFail($id);
        $conversation->title = trim($data['title']);
        $conversation->save();

        return response()->json(['data' => ['id' => $conversation->id, 'title' => $conversation->title]]);
    }

    public function destroy(Request $request, string $id): JsonResponse
    {
        $conversation = $this->owned($request)->findOrFail($id);

        $conversation->getConnection()->transaction(function () use ($conversation): void {
            $conversation->messages()->delete();
            $conversation->delete();
        });

        return response()->json(['data' => ['id' => $id]]);
    }

    public function send(Request $request, string $id): JsonResponse
    {
        $data = $request->validate(['content' => 'required|string|max:4000', 'request_key' => 'required|alpha_num:ascii|min:16|max:36']);
        $user = $request->user();

        try {
            return Cache::lock('chat:conversation:' . hash('sha256', $id), 600)->block(5, function () use ($request, $id, $data, $user): JsonResponse {
                $createdConversation = false;
                $conversation = DB::transaction(function () use ($request, $id, $data, $user, &$createdConversation): Conversation {
                    $candidate = Conversation::query()->firstOrCreate(['id' => $id], [
                        'participant_type' => $user->getMorphClass(), 'participant_id' => $user->id, 'title' => Str::limit($data['content'], 70),
                    ]);
                    $createdConversation = $candidate->wasRecentlyCreated;

                    return $this->owned($request)->findOrFail($id);
                });
                $turn = $conversation->messages()->where('request_key', $data['request_key']);

                if ((clone $turn)->exists()) {
                    abort_unless((clone $turn)->where('role', 'user')->value('content') === $data['content'], 409);
                } else {
                    $lastMessageId = $conversation->messages()->orderByDesc('id')->value('id');

                    try {
                        $agent = GaragemAssistant::make(
                            allowPdfReports: $request->routeIs('agent.conversations.send'),
                        );
                        $assistantResponse = $agent->continue($id, $user)->prompt($data['content'], timeout: 45);
                    } catch (Throwable $error) {
                        $conversation->messages()
                            ->when($lastMessageId, fn (Builder $query) => $query->where('id', '>', $lastMessageId))
                            ->delete();
                        if ($createdConversation) {
                            $conversation->delete();
                        }
                        report($error);
                        abort(503, __('chat.unavailable', [], 'pt_BR'));
                    }

                    $newMessageIds = $conversation->messages()
                        ->when($lastMessageId, fn (Builder $query) => $query->where('id', '>', $lastMessageId))
                        ->orderBy('id')->pluck('id');
                    $conversation->messages()->whereIn('id', $newMessageIds)->update(['request_key' => $data['request_key']]);

                    try {
                        resolve(RecordAgentUsage::class)->handle($assistantResponse, $user, $id, $data['request_key']);
                    } catch (Throwable $error) {
                        report($error);
                    }

                    if (blank($assistantResponse->text) || $assistantResponse->steps->last()?->finishReason === FinishReason::Length) {
                        Log::warning('AI assistant returned an incomplete final response.', [
                            'conversation_id' => $id,
                            'provider'        => config('ai.agents.garagem.provider'),
                            'model'           => config('ai.agents.garagem.model'),
                            'tool_calls'      => $assistantResponse->toolCalls->count(),
                            'tool_results'    => $assistantResponse->toolResults->count(),
                        ]);

                        $fallback = $assistantResponse->toolCalls->isNotEmpty()
                            ? __('chat.incomplete', [], 'pt_BR')
                            : __('chat.empty', [], 'pt_BR');

                        $conversation->messages()
                            ->whereIn('id', $newMessageIds)
                            ->where('role', 'assistant')
                            ->orderByDesc('id')
                            ->limit(1)
                            ->update(['content' => $fallback]);
                    }
                }

                return response()->json(['data' => $turn->orderBy('id')->get(['id', 'role', 'content'])]);
            });
        } catch (LockTimeoutException) {
            return response()->json(['message' => __('chat.busy', [], 'pt_BR')], 409);
        }
    }
}
