<?php

namespace App\Http\Controllers;

use App\Models\SupportConversation;
use App\Models\SupportMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;

class AdminChatController extends Controller
{
    /**
     * Màn hình Admin quản lý & nhắn tin 2 chiều với khách từ khung Chat AI (/admin/chats).
     */
    public function index(Request $request)
    {
        $conversations = $this->buildConversationList($request->query('filter', 'all'), $request->query('q', ''));
        $unreadTotal = (int) SupportConversation::sum('unread_admin_count');
        $adminModeCount = (int) SupportConversation::where('mode', 'ADMIN')->count();

        $activeConvId = (int) $request->query('conversation_id', $conversations[0]['id'] ?? 0);
        $activeMessages = [];
        if ($activeConvId > 0) {
            $conv = SupportConversation::find($activeConvId);
            if ($conv) {
                $conv->update(['unread_admin_count' => 0]);
                $activeMessages = $this->formatMessages($conv->messages()->get());
            }
        }

        return Inertia::render('Admin/Chats', [
            'conversations' => $conversations,
            'activeConversationId' => $activeConvId,
            'initialMessages' => $activeMessages,
            'stats' => [
                'unread_total' => $unreadTotal,
                'admin_mode_count' => $adminModeCount,
                'total' => SupportConversation::count(),
            ],
        ]);
    }

    /**
     * Polling nhẹ lấy badge tin nhắn chưa đọc (trên Header) hoặc làm mới danh sách + tin nhắn.
     */
    public function poll(Request $request)
    {
        $agg = SupportConversation::selectRaw("COUNT(*) as total_count, COALESCE(SUM(unread_admin_count), 0) as unread_total, COALESCE(SUM(CASE WHEN mode = 'ADMIN' THEN 1 ELSE 0 END), 0) as admin_mode_count")->first();
        $totalCount = (int) ($agg->total_count ?? 0);
        $unreadTotal = (int) ($agg->unread_total ?? 0);
        $adminModeCount = (int) ($agg->admin_mode_count ?? 0);

        if ($request->boolean('badge_only')) {
            return response()->json([
                'total_count' => $totalCount,
                'unread_total' => $unreadTotal,
                'admin_mode_count' => $adminModeCount,
            ]);
        }

        $conversations = $this->buildConversationList($request->query('filter', 'all'), $request->query('q', ''));
        $activeId = (int) $request->query('conversation_id', 0);
        $messages = [];
        if ($activeId > 0) {
            $conv = SupportConversation::find($activeId);
            if ($conv) {
                $afterId = (int) $request->query('after_id', 0);
                $q = $conv->messages();
                if ($afterId > 0) {
                    $q->where('id', '>', $afterId);
                }
                $messages = $this->formatMessages($q->get());
                if ($conv->unread_admin_count > 0) {
                    $conv->update(['unread_admin_count' => 0]);
                }
            }
        }

        return response()->json([
            'total_count' => $totalCount,
            'unread_total' => $unreadTotal,
            'admin_mode_count' => $adminModeCount,
            'conversations' => $conversations,
            'messages' => $messages,
        ]);
    }

    /**
     * Lấy chi tiết tin nhắn 1 phiên chat & đánh dấu Admin đã đọc.
     */
    public function messages(int $id)
    {
        $conv = SupportConversation::findOrFail($id);
        $conv->update(['unread_admin_count' => 0]);

        return response()->json([
            'conversation' => $this->formatConversation($conv),
            'messages' => $this->formatMessages($conv->messages()->get()),
        ]);
    }

    /**
     * Admin gửi tin nhắn trả lời trực tiếp cho khách hàng (tự động chuyển sang mode ADMIN).
     */
    public function reply(Request $request, int $id)
    {
        $request->validate([
            'content' => 'required|string|max:4000',
        ]);

        $conv = SupportConversation::findOrFail($id);
        $adminUser = Auth::user();
        $adminName = $adminUser?->name ?: 'Admin Nhà xe Kiến Trúc';
        $content = trim((string) $request->input('content'));

        $msg = SupportMessage::create([
            'conversation_id' => $conv->id,
            'sender_role' => 'admin',
            'sender_name' => $adminName,
            'sender_user_id' => $adminUser?->id,
            'content' => $content,
        ]);

        $conv->update([
            'mode' => 'ADMIN',
            'unread_admin_count' => 0,
            'unread_user_count' => (int) $conv->unread_user_count + 1,
            'last_message_preview' => mb_substr($content, 0, 140),
            'last_sender_role' => 'admin',
            'last_message_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => $this->formatMessages(collect([$msg]))[0],
            'conversation' => $this->formatConversation($conv->fresh()),
        ]);
    }

    /**
     * Chuyển đổi chế độ giữa Trợ lý AI (AI) và Admin trực tiếp (ADMIN).
     */
    public function toggleMode(Request $request, int $id)
    {
        $conv = SupportConversation::findOrFail($id);
        $nextMode = strtoupper((string) $request->input('mode', $conv->mode === 'ADMIN' ? 'AI' : 'ADMIN'));
        if (!in_array($nextMode, ['AI', 'ADMIN'])) {
            $nextMode = 'ADMIN';
        }

        $adminUser = Auth::user();
        $conv->update([
            'mode' => $nextMode,
            'unread_admin_count' => 0,
        ]);

        $noticeText = $nextMode === 'ADMIN'
            ? '🛡️ Admin / Nhân viên trực tổng đài đã tiếp nhận cuộc trò chuyện này để hỗ trợ trực tiếp cho anh/chị ạ.'
            : '🤖 Admin đã chuyển lại cuộc trò chuyện cho Trợ lý AI tiếp tục hỗ trợ anh/chị ạ.';

        $sysMsg = SupportMessage::create([
            'conversation_id' => $conv->id,
            'sender_role' => 'admin',
            'sender_name' => $adminUser?->name ?: 'Admin Nhà xe Kiến Trúc',
            'sender_user_id' => $adminUser?->id,
            'content' => $noticeText,
            'metadata' => ['system_notice' => true, 'mode' => $nextMode],
        ]);

        $conv->update([
            'last_message_preview' => mb_substr($noticeText, 0, 140),
            'last_sender_role' => 'admin',
            'last_message_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'mode' => $nextMode,
            'message' => $this->formatMessages(collect([$sysMsg]))[0],
            'conversation' => $this->formatConversation($conv->fresh()),
        ]);
    }

    private function buildConversationList(string $filter = 'all', string $search = ''): array
    {
        $q = SupportConversation::with('user');
        if ($filter === 'admin_needed') {
            $q->where(function ($sub) {
                $sub->where('mode', 'ADMIN')->orWhere('unread_admin_count', '>', 0);
            });
        } elseif ($filter === 'ai') {
            $q->where('mode', 'AI');
        }

        if (trim($search) !== '') {
            $s = trim($search);
            $q->where(function ($sub) use ($s) {
                $sub->where('customer_name', 'like', "%{$s}%")
                    ->orWhere('customer_phone', 'like', "%{$s}%")
                    ->orWhere('last_message_preview', 'like', "%{$s}%");
            });
        }

        return $q->orderByRaw("CASE WHEN mode = 'ADMIN' THEN 0 ELSE 1 END ASC")
            ->orderByDesc('unread_admin_count')
            ->orderByDesc('last_message_at')
            ->take(50)
            ->get()
            ->map(fn($c) => $this->formatConversation($c))
            ->values()
            ->all();
    }

    private function formatConversation(SupportConversation $c): array
    {
        return [
            'id' => $c->id,
            'session_key' => $c->session_key,
            'user_id' => $c->user_id,
            'customer_name' => $c->customer_name ?: ($c->user?->name ?: 'Khách vãng lai'),
            'customer_phone' => $c->customer_phone ?: ($c->user?->phone ?: null),
            'customer_email' => $c->customer_email ?: ($c->user?->email ?: null),
            'is_guest' => empty($c->user_id),
            'mode' => $c->mode ?: 'AI',
            'unread_admin_count' => (int) $c->unread_admin_count,
            'last_message_preview' => $c->last_message_preview,
            'last_sender_role' => $c->last_sender_role,
            'last_message_at' => $c->last_message_at ? $c->last_message_at->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m') : null,
        ];
    }

    private function formatMessages($msgs): array
    {
        return collect($msgs)->map(fn($m) => [
            'id' => $m->id,
            'sender_role' => $m->sender_role,
            'sender_name' => $m->sender_name,
            'content' => $m->content,
            'metadata' => $m->metadata,
            'time' => $m->created_at ? $m->created_at->timezone('Asia/Ho_Chi_Minh')->format('H:i d/m') : '',
        ])->values()->all();
    }
}
