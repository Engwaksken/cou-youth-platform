<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Content;
use App\Models\ContentComment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Members comment on published posts. Every comment waits for a moderator (Admin > Moderation)
 * before others can see it; the writer sees their own comment straight away, marked as waiting.
 */
final class ContentCommentController extends Controller
{
    public function store(Request $request, Content $content): RedirectResponse
    {
        abort_unless(Content::query()->published()->whereKey($content->getKey())->exists(), 404);

        $data = $request->validate([
            'body' => 'required|string|min:2|max:1000',
        ], [], ['body' => 'comment']);

        ContentComment::query()->create([
            'content_id' => $content->id,
            'user_id' => $request->user()->id,
            'body' => trim($data['body']),
            'status' => 'pending',
        ]);

        return redirect()->to(route('public.news.show', $content).'#comments')
            ->with('comment_status', 'Thanks! Your comment will appear once a moderator has checked it.');
    }

    public function destroy(Request $request, ContentComment $comment): RedirectResponse
    {
        abort_unless((int) $comment->user_id === (int) $request->user()->id, 403);
        $content = $comment->content;
        $comment->delete();

        return redirect()->to(route('public.news.show', $content).'#comments')->with('comment_status', 'Your comment was removed.');
    }
}
