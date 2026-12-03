<template>
  <div class="min-h-screen bg-slate-50 flex flex-col font-sans text-slate-800">
    <AdminHeader
      title="QUẢN LÝ CHAT AI & CSKH 2 CHIỀU"
      subtitle="Theo dõi toàn bộ cuộc trò chuyện của khách với Trợ lý AI và tiếp nhận nhắn tin trả lời trực tiếp cho khách hàng"
    />

    <main class="flex-1 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 w-full space-y-4">
      <!-- KPI nhanh -->
      <div class="grid grid-cols-3 gap-3">
        <div class="bg-white p-3.5 rounded-2xl border border-slate-200 shadow-2xs flex items-center justify-between">
          <div>
            <p class="text-[11px] font-bold text-slate-400 uppercase">Tổng Hội Thoại</p>
            <p class="text-xl font-black text-slate-900">{{ totalCount }}</p>
          </div>
          <div class="w-10 h-10 rounded-xl bg-slate-100 flex items-center justify-center text-lg">💬</div>
        </div>
        <div class="bg-amber-50 p-3.5 rounded-2xl border border-amber-200 shadow-2xs flex items-center justify-between">
          <div>
            <p class="text-[11px] font-bold text-amber-700 uppercase">Đang Kết Nối Admin</p>
            <p class="text-xl font-black text-amber-700">{{ adminModeCount }}</p>
          </div>
          <div class="w-10 h-10 rounded-xl bg-amber-100 flex items-center justify-center text-lg">🛡️</div>
        </div>
        <div class="bg-rose-50 p-3.5 rounded-2xl border border-rose-200 shadow-2xs flex items-center justify-between">
          <div>
            <p class="text-[11px] font-bold text-rose-700 uppercase">Tin Chưa Đọc</p>
            <p class="text-xl font-black text-rose-600">{{ unreadTotal }}</p>
          </div>
          <div class="w-10 h-10 rounded-xl bg-rose-100 flex items-center justify-center text-lg">🔔</div>
        </div>
      </div>

      <!-- Khung Inbox 2 cột -->
      <div class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden grid grid-cols-1 lg:grid-cols-12 min-h-[600px] max-h-[75vh]">
        <!-- Cột trái: Danh sách hội thoại -->
        <div class="lg:col-span-4 border-r border-slate-200 flex flex-col bg-slate-50/60 max-h-[75vh]">
          <div class="p-3 border-b border-slate-200 space-y-2.5 bg-white">
            <div class="flex items-center gap-1 bg-slate-100 p-1 rounded-xl text-[11px] font-bold">
              <button
                type="button"
                @click="setFilter('all')"
                class="flex-1 py-1.5 rounded-lg cursor-pointer transition"
                :class="filterMode === 'all' ? 'bg-slate-900 text-white' : 'text-slate-600 hover:bg-white'"
              >Tất cả</button>
              <button
                type="button"
                @click="setFilter('admin_needed')"
                class="flex-1 py-1.5 rounded-lg cursor-pointer transition"
                :class="filterMode === 'admin_needed' ? 'bg-red-600 text-white' : 'text-slate-600 hover:bg-white'"
              >Cần Admin</button>
              <button
                type="button"
                @click="setFilter('ai')"
                class="flex-1 py-1.5 rounded-lg cursor-pointer transition"
                :class="filterMode === 'ai' ? 'bg-emerald-600 text-white' : 'text-slate-600 hover:bg-white'"
              >Chat AI</button>
            </div>
            <input
              v-model="searchQuery"
              type="text"
              placeholder="🔍 Tìm tên khách, SĐT, nội dung..."
              class="w-full px-3 py-2 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-hidden focus:border-red-500"
            />
          </div>

          <div class="flex-1 overflow-y-auto divide-y divide-slate-100">
            <div v-if="filteredConversations.length === 0" class="p-8 text-center text-xs text-slate-400 font-semibold">
              Chưa có cuộc trò chuyện nào phù hợp.
            </div>
            <button
              v-for="conv in filteredConversations"
              :key="conv.id"
              type="button"
              @click="selectConversation(conv)"
              class="w-full text-left p-3.5 hover:bg-white transition cursor-pointer flex items-start justify-between gap-2"
              :class="activeConv?.id === conv.id ? 'bg-white border-l-4 border-l-red-600 shadow-2xs' : ''"
            >
              <div class="min-w-0 flex-1 space-y-1">
                <div class="flex items-center gap-1.5 flex-wrap">
                  <span class="font-black text-xs text-slate-900 truncate">{{ conv.customer_name }}</span>
                  <span
                    class="px-1.5 py-0.5 rounded text-[9.5px] font-black uppercase"
                    :class="conv.mode === 'ADMIN' ? 'bg-amber-100 text-amber-800 border border-amber-300' : 'bg-slate-200 text-slate-700'"
                  >
                    {{ conv.mode === 'ADMIN' ? '🛡️ Trực tiếp Admin' : '🤖 AI' }}
                  </span>
                </div>
                <div v-if="conv.customer_phone" class="text-[10.5px] font-mono text-slate-500">{{ conv.customer_phone }}</div>
                <p class="text-[11px] text-slate-500 truncate">{{ conv.last_message_preview || 'Bắt đầu hội thoại...' }}</p>
              </div>
              <div class="text-right shrink-0 space-y-1">
                <div class="text-[10px] text-slate-400 font-mono">{{ conv.last_message_at || '' }}</div>
                <span
                  v-if="conv.unread_admin_count > 0"
                  class="inline-flex items-center justify-center min-w-[20px] h-5 px-1.5 rounded-full bg-red-600 text-white text-[10px] font-black"
                >
                  {{ conv.unread_admin_count }}
                </span>
              </div>
            </button>
          </div>
        </div>

        <!-- Cột phải: Nội dung chat & Rep 2 chiều -->
        <div class="lg:col-span-8 flex flex-col max-h-[75vh] bg-white">
          <div v-if="!activeConv" class="flex-1 flex flex-col items-center justify-center text-slate-400 p-8 text-center">
            <span class="text-4xl mb-2">💬</span>
            <p class="text-sm font-bold text-slate-700">Chọn một cuộc trò chuyện bên trái để xem lịch sử &amp; nhắn trả lời khách</p>
            <p class="text-xs mt-1">Admin có thể xem cả tin khách hỏi AI trước đó và tiếp nhận trả lời trực tiếp.</p>
          </div>

          <template v-else>
            <!-- Header cuộc trò chuyện -->
            <div class="p-3.5 border-b border-slate-200 flex items-center justify-between flex-wrap gap-2 bg-slate-50/70">
              <div>
                <div class="flex items-center gap-2">
                  <h3 class="font-black text-sm text-slate-900">{{ activeConv.customer_name }}</h3>
                  <span v-if="activeConv.is_guest" class="px-2 py-0.5 rounded-full bg-slate-200 text-slate-600 text-[10px] font-bold">Khách vãng lai</span>
                  <span v-else class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 text-[10px] font-bold">Thành viên</span>
                </div>
                <p class="text-[11px] text-slate-500 mt-0.5">
                  <span v-if="activeConv.customer_phone">📞 {{ activeConv.customer_phone }}</span>
                  <span v-if="activeConv.customer_email"> • ✉️ {{ activeConv.customer_email }}</span>
                </p>
              </div>

              <div class="flex items-center gap-2">
                <button
                  type="button"
                  @click="toggleConversationMode(activeConv.mode === 'ADMIN' ? 'AI' : 'ADMIN')"
                  :disabled="isTogglingMode"
                  class="px-3 py-1.5 rounded-xl text-xs font-black transition cursor-pointer border"
                  :class="activeConv.mode === 'ADMIN'
                    ? 'bg-emerald-600 hover:bg-emerald-700 text-white border-emerald-700'
                    : 'bg-amber-500 hover:bg-amber-600 text-white border-amber-600'"
                >
                  {{ activeConv.mode === 'ADMIN' ? '🤖 Chuyển lại cho AI' : '🛡️ Tiếp nhận trả lời (Tạm tắt AI)' }}
                </button>
              </div>
            </div>

            <!-- Danh sách tin nhắn -->
            <div ref="msgScrollRef" class="flex-1 overflow-y-auto p-4 space-y-3 bg-slate-50/40">
              <div
                v-for="m in messages"
                :key="m.id"
                class="flex flex-col"
                :class="m.sender_role === 'admin' ? 'items-end' : (m.sender_role === 'user' ? 'items-start' : 'items-start')"
              >
                <div class="text-[10px] font-bold mb-0.5 px-1"
                  :class="m.sender_role === 'admin' ? 'text-red-600' : (m.sender_role === 'ai' ? 'text-indigo-600' : 'text-slate-500')"
                >
                  <span v-if="m.sender_role === 'admin'">🛡️ {{ m.sender_name || 'Admin Nhà xe' }}</span>
                  <span v-else-if="m.sender_role === 'ai'">🤖 {{ m.sender_name || 'Trợ lý AI' }}</span>
                  <span v-else>👤 {{ m.sender_name || activeConv.customer_name }}</span>
                  <span class="font-mono text-slate-400 ml-1.5">{{ m.time }}</span>
                </div>

                <div
                  class="max-w-[80%] px-3.5 py-2.5 rounded-2xl text-xs leading-relaxed shadow-2xs"
                  :class="m.sender_role === 'admin'
                    ? 'bg-red-600 text-white rounded-tr-xs'
                    : (m.sender_role === 'ai'
                      ? 'bg-indigo-50 border border-indigo-200 text-slate-800 rounded-tl-xs'
                      : 'bg-white border border-slate-200 text-slate-900 rounded-tl-xs')"
                >
                  <div v-html="formatChatText(m.content)"></div>
                  <div v-if="m.metadata && m.metadata.booking_code" class="mt-1.5 pt-1 border-t border-black/10 text-[10.5px] font-mono font-bold opacity-80">
                    🎫 Liên quan mã vé: {{ m.metadata.booking_code }}
                  </div>
                </div>
              </div>
            </div>

            <!-- Gợi ý trả lời nhanh + Ô nhập rep -->
            <div class="p-3 border-t border-slate-200 bg-white space-y-2">
              <div v-if="actionError" class="px-3 py-1.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-700 text-[11px] font-bold flex items-center justify-between">
                <span>⚠️ {{ actionError }}</span>
                <button type="button" @click="actionError = ''" class="text-rose-500 hover:text-rose-800 cursor-pointer">✕</button>
              </div>
              <div class="flex items-center gap-1.5 flex-wrap text-[10.5px]">
                <button
                  type="button"
                  @click="replyDraft = 'Chào anh/chị, Admin Nhà xe Kiến Trúc đã tiếp nhận thông tin ạ. Anh/chị cần em hỗ trợ chi tiết gì thêm cứ nhắn tại đây nhé!'"
                  class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold cursor-pointer"
                >Chào &amp; tiếp nhận</button>
                <button
                  type="button"
                  @click="replyDraft = 'Anh/chị vui lòng gọi hoặc nhắn Zalo số Hotline 0906 123 931 kèm mã vé để bộ phận điều hành xử lý ngay cho mình nhé!'"
                  class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold cursor-pointer"
                >Gửi Hotline / Zalo 0906 123 931</button>
              </div>

              <form @submit.prevent="sendAdminReply" class="flex items-center gap-2">
                <input
                  v-model="replyDraft"
                  type="text"
                  placeholder="Nhập tin nhắn trả lời trực tiếp cho khách (sẽ gửi vào khung chat của khách)..."
                  class="flex-1 px-3.5 py-2.5 text-xs bg-slate-50 border border-slate-200 rounded-xl focus:bg-white focus:outline-hidden focus:border-red-500"
                />
                <button
                  type="submit"
                  :disabled="isSendingReply || !replyDraft.trim()"
                  class="px-4 py-2.5 rounded-xl bg-red-600 hover:bg-red-700 disabled:opacity-40 text-white font-black text-xs cursor-pointer transition shrink-0"
                >
                  {{ isSendingReply ? 'Đang gửi...' : 'Gửi Khách ➔' }}
                </button>
              </form>
            </div>
          </template>
        </div>
      </div>
    </main>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, nextTick } from 'vue';
import axios from 'axios';
import AdminHeader from '@/Components/AdminHeader.vue';

const props = defineProps({
  conversations: Array,
  activeConversationId: Number,
  initialMessages: Array,
  stats: Object,
});

const convList = ref(props.conversations || []);
const filterMode = ref('all');
const searchQuery = ref('');
const activeConv = ref(convList.value.find(c => c.id === props.activeConversationId) || convList.value[0] || null);
const messages = ref(props.initialMessages || []);
const replyDraft = ref('');
const isSendingReply = ref(false);
const isTogglingMode = ref(false);
const actionError = ref('');
const totalCount = ref(props.stats?.total ?? convList.value.length);
const unreadTotal = ref(props.stats?.unread_total || 0);
const adminModeCount = ref(props.stats?.admin_mode_count || 0);
const msgScrollRef = ref(null);
let pollTimer = null;
let isPolling = false;
let isDestroyed = false;

const formatChatText = (raw) => {
  const esc = String(raw || '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;');
  return esc
    .replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>')
    .replace(/`([^`]+)`/g, '<code class="px-1 py-0.5 rounded bg-black/5 font-mono text-[11px]">$1</code>')
    .replace(/\*(?!\s)([^*]+?)\*/g, '<em>$1</em>')
    .replace(/\n/g, '<br/>');
};

const filteredConversations = computed(() => {
  return convList.value.filter(c => {
    if (filterMode.value === 'admin_needed' && c.mode !== 'ADMIN' && (c.unread_admin_count || 0) <= 0) return false;
    if (filterMode.value === 'ai' && c.mode !== 'AI') return false;
    if (searchQuery.value.trim()) {
      const q = searchQuery.value.trim().toLowerCase();
      return (c.customer_name || '').toLowerCase().includes(q)
        || (c.customer_phone || '').toLowerCase().includes(q)
        || (c.last_message_preview || '').toLowerCase().includes(q);
    }
    return true;
  });
});

const scrollBottom = () => {
  nextTick(() => {
    if (msgScrollRef.value) {
      msgScrollRef.value.scrollTop = msgScrollRef.value.scrollHeight;
    }
  });
};

const setFilter = (mode) => {
  filterMode.value = mode;
};

const selectConversation = async (conv) => {
  activeConv.value = conv;
  try {
    const res = await axios.get(`/admin/chats/${conv.id}/messages`);
    messages.value = res.data.messages || [];
    if (res.data.conversation) {
      activeConv.value = res.data.conversation;
      const idx = convList.value.findIndex(x => x.id === conv.id);
      if (idx >= 0) convList.value[idx] = res.data.conversation;
    }
    scrollBottom();
  } catch (e) {}
};

const sendAdminReply = async () => {
  if (!activeConv.value || !replyDraft.value.trim() || isSendingReply.value) return;
  const text = replyDraft.value.trim();
  actionError.value = '';
  isSendingReply.value = true;
  try {
    const res = await axios.post(`/admin/chats/${activeConv.value.id}/reply`, { content: text });
    if (res.data?.message) {
      messages.value.push(res.data.message);
    }
    if (res.data?.conversation) {
      activeConv.value = res.data.conversation;
      const idx = convList.value.findIndex(x => x.id === res.data.conversation.id);
      if (idx >= 0) convList.value[idx] = res.data.conversation;
    }
    replyDraft.value = '';
    scrollBottom();
  } catch (err) {
    actionError.value = err?.response?.data?.message || 'Kết nối mạng vừa bị gián đoạn, vui lòng bấm Gửi lại giúp Admin nhé.';
  } finally {
    isSendingReply.value = false;
  }
};

const toggleConversationMode = async (nextMode) => {
  if (!activeConv.value || isTogglingMode.value) return;
  actionError.value = '';
  isTogglingMode.value = true;
  try {
    const res = await axios.post(`/admin/chats/${activeConv.value.id}/mode`, { mode: nextMode });
    if (res.data?.message) {
      messages.value.push(res.data.message);
    }
    if (res.data?.conversation) {
      activeConv.value = res.data.conversation;
      const idx = convList.value.findIndex(x => x.id === res.data.conversation.id);
      if (idx >= 0) convList.value[idx] = res.data.conversation;
    }
    scrollBottom();
  } catch (err) {
    actionError.value = err?.response?.data?.message || 'Không thể chuyển chế độ lúc này do lỗi kết nối.';
  } finally {
    isTogglingMode.value = false;
  }
};

const scheduleNextPoll = () => {
  if (isDestroyed) return;
  if (pollTimer) clearTimeout(pollTimer);
  pollTimer = setTimeout(pollUpdates, 4500);
};

const pollUpdates = async () => {
  if (isDestroyed) return;
  if (document.hidden || isPolling) {
    scheduleNextPoll();
    return;
  }
  isPolling = true;
  try {
    const lastId = messages.value.length ? messages.value[messages.value.length - 1].id : 0;
    const res = await axios.get('/admin/chats/poll', {
      params: {
        filter: filterMode.value,
        q: searchQuery.value,
        conversation_id: activeConv.value?.id || 0,
        after_id: lastId,
      },
      timeout: 12000,
    });
    totalCount.value = res.data.total_count ?? totalCount.value;
    unreadTotal.value = res.data.unread_total ?? unreadTotal.value;
    adminModeCount.value = res.data.admin_mode_count ?? adminModeCount.value;
    if (Array.isArray(res.data.conversations)) {
      convList.value = res.data.conversations;
    }
    if (Array.isArray(res.data.messages) && res.data.messages.length > 0) {
      const existingIds = new Set(messages.value.map(m => m.id));
      const added = res.data.messages.filter(m => !existingIds.has(m.id));
      if (added.length > 0) {
        messages.value.push(...added);
        scrollBottom();
      }
    }
  } catch (e) {
  } finally {
    isPolling = false;
    scheduleNextPoll();
  }
};

onMounted(() => {
  scrollBottom();
  scheduleNextPoll();
});

onUnmounted(() => {
  isDestroyed = true;
  if (pollTimer) clearTimeout(pollTimer);
});
</script>
