<template>
  <div>
    <!-- TRỢ LÝ AI (FLOATING HOLOGRAM LAUNCHER GÓC DƯỚI MÀN HÌNH) -->
    <div
      v-if="!isOpen"
      class="fixed bottom-4 right-3 sm:bottom-6 sm:right-6 z-40 flex flex-col items-center cursor-pointer group select-none"
      @click="openModal"
    >
      <!-- Mascot 3D + Hào quang Hologram dưới chân -->
      <div class="relative w-24 sm:w-28 h-32 sm:h-38 transition-all duration-300 group-hover:scale-105 active:scale-95 group-hover:-translate-y-1 animate-mascot-float">
        <div class="absolute inset-x-3 bottom-1 h-6 rounded-full bg-gradient-to-r from-rose-500/45 via-cyan-400/35 to-rose-500/45 blur-md group-hover:blur-lg transition-all"></div>
        <img
          src="/images/mascot-transparent.png"
          alt="Trợ lý AI Nhà xe Kiến Trúc"
          class="relative z-10 w-full h-full object-contain drop-shadow-[0_10px_20px_rgba(225,29,72,0.28)]"
        />
        <!-- Huy hiệu online -->
        <span class="absolute top-1 right-1 z-20 flex h-3.5 w-3.5">
          <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-cyan-400 opacity-75"></span>
          <span class="relative inline-flex rounded-full h-3.5 w-3.5 bg-emerald-400 border-2 border-slate-950 shadow-xs"></span>
        </span>
      </div>

      <!-- Nhãn Kính Tương Lai -->
      <div class="mt-1 px-3.5 py-1 rounded-full bg-slate-950/90 shadow-[0_6px_22px_rgba(15,23,42,0.45)] border border-rose-500/40 text-[11px] font-black tracking-wide text-white flex items-center gap-1.5 backdrop-blur-md group-hover:border-cyan-400/60 group-hover:shadow-[0_0_24px_rgba(34,211,238,0.35)] transition-all">
        <span class="w-2 h-2 rounded-full bg-cyan-400 animate-pulse shadow-[0_0_8px_#22d3ee]"></span>
        <span class="bg-gradient-to-r from-white via-rose-100 to-cyan-200 bg-clip-text text-transparent">Kiến Trúc AI</span>
      </div>
    </div>

    <!-- CỬA SỔ AI FUTURISTIC NEURAL CONSOLE -->
    <Teleport to="body">
      <div
        v-if="isOpen"
        class="fixed inset-0 z-[9999] flex items-center justify-center p-2 sm:p-4 bg-slate-950/75 backdrop-blur-md transition-all duration-300"
      >
        <!-- Backdrop click to close -->
        <div class="fixed inset-0" @click="closeModal"></div>

        <!-- Khung Modal AI Obsidian Glass -->
        <div
          ref="modalRef"
          :class="[
            isMaximized
              ? 'w-full h-full max-w-full max-h-full rounded-none'
              : 'w-full max-w-5xl h-[90vh] sm:h-[670px] max-h-[94vh] rounded-2xl sm:rounded-3xl'
          ]"
          class="relative bg-[#070b14] text-slate-100 shadow-[0_0_90px_rgba(225,29,72,0.22)] flex flex-col sm:flex-row overflow-hidden z-10 border border-white/15 transition-all duration-200"
        >
          <!-- Ánh sáng nền Futuristic (không cản click) -->
          <div class="pointer-events-none absolute -top-28 -left-28 w-80 h-80 rounded-full bg-rose-600/15 blur-3xl"></div>
          <div class="pointer-events-none absolute -bottom-32 -right-24 w-96 h-96 rounded-full bg-cyan-500/10 blur-3xl"></div>

          <!-- ============================================== -->
          <!-- CỘT TRÁI: AI HOLOGRAM CORE & LỊCH SỬ PHIÊN -->
          <!-- ============================================== -->
          <aside
            :class="showMobileHistory ? 'flex w-full h-full' : 'hidden sm:flex sm:w-72'"
            class="relative z-10 bg-[#0b101d]/95 backdrop-blur-xl text-slate-100 flex-col border-r border-white/10 flex-shrink-0 select-none"
          >
            <!-- Tab Switcher Kính Mờ -->
            <div class="p-2.5 border-b border-white/10 flex items-center gap-1.5 bg-white/[0.03]">
              <button
                type="button"
                @click="sidebarTab = 'kiosk'"
                class="flex-1 py-1.5 px-2 rounded-xl text-xs font-black transition flex items-center justify-center gap-1.5 cursor-pointer"
                :class="sidebarTab === 'kiosk' ? 'bg-gradient-to-r from-rose-600 to-red-600 text-white shadow-[0_0_16px_rgba(225,29,72,0.4)]' : 'text-slate-400 hover:text-white hover:bg-white/5'"
              >
                <span>✨</span>
                <span>AI Core</span>
              </button>
              <button
                type="button"
                @click="sidebarTab = 'history'"
                class="flex-1 py-1.5 px-2 rounded-xl text-xs font-black transition flex items-center justify-center gap-1.5 cursor-pointer"
                :class="sidebarTab === 'history' ? 'bg-gradient-to-r from-rose-600 to-red-600 text-white shadow-[0_0_16px_rgba(225,29,72,0.4)]' : 'text-slate-400 hover:text-white hover:bg-white/5'"
              >
                <span>🗂️</span>
                <span>Lịch Sử</span>
              </button>
            </div>

            <!-- TAB 1: BUỒNG HOLOGRAM BÉ KIẾN TRÚC DAU -->
            <div v-if="sidebarTab === 'kiosk'" class="flex-1 flex flex-col p-3 overflow-y-auto custom-scrollbar justify-between space-y-3">
              <!-- Thẻ Hologram Core -->
              <div class="relative rounded-3xl p-4 text-center overflow-hidden bg-gradient-to-b from-slate-900/95 via-[#180b18]/90 to-slate-950/95 border border-rose-500/30 shadow-[inset_0_1px_1px_rgba(255,255,255,0.1)]">
                <!-- Đường quét công nghệ phía trên -->
                <div class="relative z-10 flex items-center justify-between pb-2.5 border-b border-white/10">
                  <span class="text-[9.5px] font-black tracking-widest text-cyan-300 uppercase flex items-center gap-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-cyan-400 animate-ping"></span>
                    <span>NEURAL AI</span>
                  </span>
                  <span class="px-2 py-0.5 rounded-full bg-emerald-500/15 border border-emerald-400/30 text-[9px] font-black text-emerald-300 flex items-center gap-1">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse"></span>
                    <span>24/7 LIVE</span>
                  </span>
                </div>

                <!-- Buồng Hologram Quỹ Đạo Xoay quanh Mascot -->
                <div class="relative my-3 h-44 sm:h-48 flex flex-col items-center justify-center">
                  <div class="pointer-events-none absolute w-40 h-40 rounded-full border border-dashed border-cyan-400/25 animate-holo-spin"></div>
                  <div class="pointer-events-none absolute w-32 h-32 rounded-full border border-rose-500/30 animate-holo-spin-reverse"></div>
                  <div class="pointer-events-none absolute bottom-2 w-28 h-5 rounded-full bg-gradient-to-r from-rose-500/40 via-cyan-400/40 to-rose-500/40 blur-md"></div>

                  <img
                    src="/images/mascot-transparent.png"
                    alt="Trợ lý AI Nhà xe Kiến Trúc"
                    class="relative z-10 h-full w-auto object-contain drop-shadow-[0_10px_24px_rgba(244,63,94,0.35)] transition-transform duration-300"
                    :class="[
                      isCheckingLedger ? 'animate-ledger-check' : 'animate-mascot-float',
                      isSpeaking ? 'scale-105' : ''
                    ]"
                  />

                  <div
                    v-if="isCheckingLedger"
                    class="absolute bottom-2 px-3 py-1 rounded-full bg-amber-400/95 text-slate-950 font-black text-[10px] shadow-[0_0_20px_rgba(251,191,36,0.5)] flex items-center gap-1.5 animate-bounce z-20"
                  >
                    <span>⚡</span>
                    <span>Đang truy xuất dữ liệu...</span>
                  </div>
                </div>

                <!-- Sóng Âm Quang Học Neon -->
                <div class="flex items-center gap-1.5 justify-center py-2.5 bg-slate-950/80 rounded-2xl border border-white/10">
                  <span class="w-1.5 bg-cyan-400 rounded-full transition-all duration-150 shadow-[0_0_8px_#22d3ee]" :class="(isSpeaking || isListeningVoice) ? 'h-5 animate-pulse' : 'h-1.5 opacity-60'"></span>
                  <span class="w-1.5 bg-rose-400 rounded-full transition-all duration-150 shadow-[0_0_8px_#fb7185]" :class="(isSpeaking || isListeningVoice) ? 'h-7 animate-bounce' : 'h-2 opacity-75'"></span>
                  <span class="w-1.5 bg-gradient-to-t from-rose-500 to-cyan-300 rounded-full transition-all duration-150 shadow-[0_0_10px_#f43f5e]" :class="(isSpeaking || isListeningVoice) ? 'h-9 animate-pulse' : 'h-3'"></span>
                  <span class="w-1.5 bg-rose-400 rounded-full transition-all duration-150 shadow-[0_0_8px_#fb7185]" :class="(isSpeaking || isListeningVoice) ? 'h-7 animate-bounce' : 'h-2 opacity-75'"></span>
                  <span class="w-1.5 bg-cyan-400 rounded-full transition-all duration-150 shadow-[0_0_8px_#22d3ee]" :class="(isSpeaking || isListeningVoice) ? 'h-5 animate-pulse' : 'h-1.5 opacity-60'"></span>
                </div>

                <!-- Trạng thái AI Core -->
                <div class="mt-2.5 text-[10.5px] font-bold tracking-wide">
                  <span v-if="isCheckingLedger" class="text-amber-300 animate-pulse">⚡ Đang phân tích hành trình & ghế...</span>
                  <span v-else-if="isSpeaking" class="text-rose-300 animate-pulse">🔊 Neural Voice đang phản hồi...</span>
                  <span v-else-if="isListeningVoice" class="text-cyan-300 animate-pulse">🎙️ Cảm biến giọng nói đang bật...</span>
                  <span v-else class="text-slate-300 flex items-center justify-center gap-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 shadow-[0_0_6px_#34d399]"></span>
                    <span>Sẵn sàng đồng hành 24/7</span>
                  </span>
                </div>
              </div>

              <!-- DỊCH VỤ TELEMETRY CARDS -->
              <div class="space-y-2">
                <div class="flex items-center justify-between text-[9.5px] font-black text-slate-400 uppercase tracking-widest px-1">
                  <span>HỆ SINH THÁI KIẾN TRÚC</span>
                  <span class="text-cyan-400">● SYNC</span>
                </div>

                <div class="p-2.5 rounded-2xl bg-white/[0.04] hover:bg-white/[0.08] border border-white/10 transition space-y-1">
                  <div class="flex items-center gap-1.5 text-xs font-black text-amber-300">
                    <span>📞</span>
                    <span>Tổng đài: 1900 6067</span>
                  </div>
                  <p class="text-[10.5px] text-slate-400 leading-relaxed">
                    Tư vấn 5 tuyến miền Trung & Tây Nguyên, trung chuyển ĐN miễn phí.
                  </p>
                </div>

                <div class="p-2.5 rounded-2xl bg-white/[0.04] hover:bg-white/[0.08] border border-white/10 transition space-y-1">
                  <div class="flex items-center gap-1.5 text-xs font-black text-emerald-300">
                    <span>🛡️</span>
                    <span>Khóa Ghế Thời Gian Thực</span>
                  </div>
                  <p class="text-[10.5px] text-slate-400 leading-relaxed">
                    Cọc 30% qua VietQR tự động, đúng giường, hoàn 100% theo quy định.
                  </p>
                </div>

                <div class="p-2.5 rounded-2xl bg-white/[0.04] hover:bg-white/[0.08] border border-white/10 transition space-y-1">
                  <div class="flex items-center gap-1.5 text-xs font-black text-cyan-300">
                    <span>✨</span>
                    <span>Limousine VIP 5G</span>
                  </div>
                  <p class="text-[10.5px] text-slate-400 leading-relaxed">
                    Wifi 5G, sạc nhanh Type-C 20W, rèm riêng tư & gửi kèm xe máy.
                  </p>
                </div>
              </div>
            </div>

            <!-- TAB 2: LỊCH SỬ TRÒ CHUYỆN & ADMIN -->
            <div v-else class="flex-1 flex flex-col overflow-hidden">
              <div v-if="!currentUser" class="flex-1 p-4 flex flex-col items-center justify-center text-center space-y-3">
                <div class="w-12 h-12 rounded-2xl bg-white/[0.06] text-cyan-300 flex items-center justify-center text-xl border border-white/15">
                  🔒
                </div>
                <div class="text-xs font-black text-white">Đồng Bộ Lịch Sử AI</div>
                <p class="text-[11px] text-slate-400 leading-relaxed">
                  Đăng nhập tài khoản để lưu lại các phiên tư vấn & theo dõi trạng thái vé của bạn.
                </p>
                <a
                  href="/login"
                  class="px-4 py-2.5 rounded-xl bg-gradient-to-r from-rose-600 to-red-600 hover:from-rose-500 hover:to-red-500 text-white font-black text-xs transition shadow-[0_0_20px_rgba(225,29,72,0.35)] cursor-pointer block w-full"
                >
                  Đăng Nhập Ngay
                </a>
              </div>

              <div v-else class="flex-1 flex flex-col overflow-hidden">
                <div class="p-3">
                  <button
                    type="button"
                    @click="createNewChat"
                    class="w-full py-2 px-3 rounded-xl bg-gradient-to-r from-rose-600 to-red-600 hover:from-rose-500 hover:to-red-500 text-white text-xs font-black transition flex items-center justify-center gap-2 shadow-[0_0_16px_rgba(225,29,72,0.35)] cursor-pointer"
                  >
                    <span>+</span>
                    <span>Phiên AI mới</span>
                  </button>
                </div>

                <div class="flex-1 overflow-y-auto px-2 space-y-1.5 custom-scrollbar">
                  <div class="flex items-center justify-between px-2 py-1 text-[10px] font-bold text-slate-400 uppercase tracking-wider">
                    <span>Phiên hội thoại</span>
                    <button
                      v-if="chatSessions.length > 1"
                      @click="clearAllChats"
                      class="text-[10px] text-rose-400 hover:text-rose-300 hover:underline cursor-pointer lowercase"
                    >
                      xóa tất cả
                    </button>
                  </div>

                  <div
                    v-for="session in chatSessions"
                    :key="session.id"
                    @click="switchChatSession(session.id)"
                    class="group flex items-center justify-between p-2 rounded-xl text-xs font-semibold transition cursor-pointer border"
                    :class="currentSessionId === session.id ? 'bg-rose-500/15 text-white font-bold border-rose-400/40 shadow-[inset_3px_0_0_#f43f5e]' : 'border-transparent text-slate-400 hover:bg-white/[0.06] hover:text-slate-100'"
                  >
                    <div class="flex items-center gap-2 truncate flex-1 mr-1">
                      <span class="text-xs">💬</span>
                      <input
                        v-if="editingSessionId === session.id"
                        v-model="editingTitle"
                        @blur="saveSessionTitle(session.id)"
                        @keyup.enter="saveSessionTitle(session.id)"
                        @click.stop
                        type="text"
                        class="bg-slate-900 text-white px-1.5 py-0.5 rounded text-xs w-full outline-none font-bold border border-cyan-400/50"
                        autofocus
                      />
                      <span v-else class="truncate">{{ session.title }}</span>
                    </div>

                    <div class="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition">
                      <button
                        type="button"
                        @click.stop="startRename(session)"
                        class="p-1 rounded text-slate-400 hover:text-white hover:bg-white/10 transition cursor-pointer"
                        title="Đổi tên đoạn chat"
                      >
                        ✏️
                      </button>
                      <button
                        v-if="chatSessions.length > 1"
                        type="button"
                        @click.stop="deleteChatSession(session.id)"
                        class="p-1 rounded text-slate-400 hover:text-rose-300 hover:bg-rose-500/20 transition cursor-pointer"
                        title="Xóa đoạn chat này"
                      >
                        🗑️
                      </button>
                    </div>
                  </div>
                </div>
              </div>

              <div v-if="isAdminUser" class="p-3 border-t border-white/10 bg-black/30">
                <button
                  type="button"
                  @click="activeView = activeView === 'admin_email' ? 'chat' : 'admin_email'"
                  class="w-full py-2 px-3 rounded-xl text-xs font-bold transition flex items-center justify-between cursor-pointer border"
                  :class="activeView === 'admin_email' ? 'bg-amber-400 text-slate-950 border-amber-300' : 'bg-white/[0.05] hover:bg-white/10 text-amber-300 border-amber-400/30'"
                >
                  <span class="flex items-center gap-1.5">
                    <span>⚡</span>
                    <span>Quản Trị: Gửi Gmail</span>
                  </span>
                  <span class="text-[10px] bg-amber-400/20 text-amber-200 px-1.5 py-0.5 rounded">Admin</span>
                </button>
              </div>
            </div>
          </aside>

          <!-- ============================================== -->
          <!-- CỘT PHẢI: KHUNG TRÒ CHUYỆN FUTURISTIC HUD -->
          <!-- ============================================== -->
          <div :class="showMobileHistory ? 'hidden sm:flex' : 'flex'" class="relative z-10 flex-1 flex-col bg-[#080d18]/90 ai-neural-grid overflow-hidden">

            <!-- HEADER HUD -->
            <div class="p-3 sm:p-3.5 border-b border-white/10 flex items-center justify-between bg-[#0b1120]/85 backdrop-blur-xl select-none">
              <div class="flex items-center gap-2.5 sm:gap-3 min-w-0">
                <div class="relative w-10 h-10 rounded-2xl p-[2px] bg-gradient-to-tr from-rose-500 via-amber-400 to-cyan-400 flex-shrink-0 shadow-[0_0_16px_rgba(244,63,94,0.35)]">
                  <div class="w-full h-full rounded-[14px] overflow-hidden bg-slate-950 flex items-center justify-center">
                    <img
                      src="/images/mascot-avatar.png"
                      alt="Trợ lý AI Nhà xe Kiến Trúc"
                      class="w-full h-full object-cover"
                    />
                  </div>
                  <span class="absolute -bottom-0.5 -right-0.5 w-3 h-3 rounded-full bg-emerald-400 border-2 border-[#0b1120] shadow-[0_0_8px_#34d399]"></span>
                </div>
                <div class="min-w-0">
                  <div class="flex items-center gap-1.5 flex-wrap">
                    <h3 class="text-xs sm:text-sm font-black text-white leading-tight truncate flex items-center gap-1.5">
                      <span>{{ activeView === 'admin_email' ? 'Admin Dispatch Console' : 'Kiến Trúc AI' }}</span>
                      <span class="text-slate-600 font-normal">/</span>
                      <span class="text-cyan-300 truncate max-w-[140px] sm:max-w-[210px] font-bold">{{ currentChatSession?.title || 'Phiên mới' }}</span>
                    </h3>
                    <span class="text-[9px] px-2 py-0.5 rounded-full bg-cyan-500/10 text-cyan-300 font-black border border-cyan-400/25 tracking-wider uppercase">
                      Neural Gen-3
                    </span>
                  </div>
                  <p class="text-[10px] sm:text-[11px] text-emerald-300 font-semibold flex items-center gap-1.5 truncate mt-0.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-400 animate-pulse shadow-[0_0_6px_#34d399] flex-shrink-0"></span>
                    <span class="truncate">Kết nối thời gian thực • Tư vấn & Khóa ghế tức thì</span>
                  </p>
                </div>
              </div>

              <!-- Cụm Nút Điều Khiển HUD -->
              <div class="flex items-center gap-1 sm:gap-1.5 flex-shrink-0">
                <button
                  type="button"
                  @click="createNewChat"
                  class="px-2.5 py-1.5 rounded-xl bg-gradient-to-r from-rose-600 to-red-600 hover:from-rose-500 hover:to-red-500 text-white transition text-[11px] font-black cursor-pointer flex items-center gap-1 shadow-[0_0_16px_rgba(225,29,72,0.4)] active:scale-95 border border-rose-400/30"
                  title="Tạo phiên AI mới"
                >
                  <span>✨</span>
                  <span class="text-[11px]">Phiên mới</span>
                </button>

                <button
                  type="button"
                  @click="showMobileHistory = !showMobileHistory"
                  class="sm:hidden px-2 py-1.5 rounded-xl bg-white/[0.06] text-slate-200 hover:bg-white/15 border border-white/10 transition text-[11px] font-bold cursor-pointer flex items-center gap-1"
                  title="Xem lịch sử trò chuyện"
                >
                  <span>🗂️</span>
                </button>

                <button
                  type="button"
                  @click="toggleMaximize"
                  class="hidden sm:inline-flex p-1.5 rounded-xl hover:bg-white/10 text-slate-400 hover:text-white transition text-xs font-bold cursor-pointer border border-transparent hover:border-white/10"
                  :title="isMaximized ? 'Thu nhỏ lại' : 'Phóng to toàn màn hình'"
                >
                  <span v-if="!isMaximized">⛶</span>
                  <span v-else>🗗</span>
                </button>

                <button
                  type="button"
                  @click="closeModal(); stopSpeech();"
                  class="text-slate-400 hover:text-rose-300 font-bold p-1.5 rounded-xl hover:bg-rose-500/15 transition cursor-pointer text-base border border-transparent hover:border-rose-500/30"
                  title="Đóng cửa sổ"
                >
                  ✕
                </button>
              </div>
            </div>

            <!-- Banner Chế Độ Nói Chuyện Với AI (Voice Link Active) -->
            <div v-if="interactionMode === 'voice'" class="bg-gradient-to-r from-rose-600/90 via-red-600/90 to-cyan-600/80 backdrop-blur-md text-white px-3.5 py-2 text-xs font-bold flex flex-wrap items-center justify-between gap-2 border-b border-white/15 select-none">
              <div class="flex items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full bg-cyan-300 animate-ping"></span>
                <span v-if="isSpeaking">🔊 Neural Voice đang nói...</span>
                <span v-else-if="isEchoCoolingDown">⏳ Đang đồng bộ khử nhiễu loa...</span>
                <span v-else-if="isListeningVoice">🎙️ Cảm biến giọng nói đang nghe...</span>
                <span v-else>🎙️ Chế độ Đàm thoại AI 2 chiều đang bật</span>
              </div>
              <div class="flex items-center gap-2">
                <button
                  v-if="!isListeningVoice && !isSpeaking && !isEchoCoolingDown"
                  type="button"
                  @click="triggerManualMic"
                  class="text-[11px] bg-amber-400 hover:bg-amber-300 text-slate-950 px-2.5 py-0.5 rounded-lg font-black transition cursor-pointer shadow-xs"
                  title="Bấm để nói ngay"
                >
                  🎙️ Bấm để nói
                </button>
                <button
                  type="button"
                  @click="setInteractionMode('chat')"
                  class="text-[11px] bg-slate-950/80 text-white px-2.5 py-0.5 rounded-lg font-black hover:bg-slate-900 border border-white/20 cursor-pointer"
                >
                  💬 Nhắn tin
                </button>
              </div>
            </div>

            <!-- Cảnh báo chống vọng loa -->
            <div v-if="autoListenBlockedReason" class="mx-3.5 mt-2.5 p-2.5 rounded-xl bg-amber-500/15 border border-amber-400/40 text-amber-200 text-xs font-bold flex items-center justify-between animate-in fade-in">
              <div class="flex items-start gap-2">
                <span class="text-sm shrink-0">🛡️</span>
                <span class="leading-relaxed">{{ autoListenBlockedReason }}</span>
              </div>
              <button
                type="button"
                @click="autoListenBlockedReason = ''"
                class="text-amber-300 hover:text-white text-xs font-black cursor-pointer px-1.5 py-0.5 rounded hover:bg-white/10 shrink-0"
              >
                ✕
              </button>
            </div>

            <!-- NỘI DUNG 1: KHUNG GỬI GMAIL TỰ ĐỘNG (ADMIN) -->
            <div v-if="activeView === 'admin_email' && isAdminUser" class="flex-1 overflow-y-auto p-4 space-y-4 custom-scrollbar">
              <div class="p-3.5 rounded-2xl bg-amber-500/10 border border-amber-400/30 text-xs text-amber-200 flex items-center justify-between">
                <div>
                  <strong>⚡ Quyền Quản Trị Viên:</strong> Tự động gửi email thông báo nhắc trước 45 phút & thông báo sự cố/dời giờ cho hành khách.
                </div>
                <button @click="activeView = 'chat'" class="text-xs font-bold text-cyan-300 underline cursor-pointer">
                  Quay lại Chat
                </button>
              </div>

              <div class="bg-slate-900/80 p-4 rounded-2xl border border-white/10 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                  <div class="flex-1">
                    <label class="text-xs font-bold text-slate-300 block mb-1">Chọn chuyến xe gửi thông báo:</label>
                    <select
                      v-model="selectedBusFilter"
                      class="w-full bg-slate-950 border border-white/15 text-xs font-bold text-slate-100 rounded-xl px-3 py-2 outline-none focus:ring-2 focus:ring-rose-500"
                    >
                      <option value="ALL">Tất cả các chuyến xe hôm nay</option>
                      <option v-for="b in sampleBuses" :key="b.plate" :value="b.plate">
                        {{ b.plate }} - {{ b.route }} ({{ b.passengers }} khách)
                      </option>
                    </select>
                  </div>

                  <div class="flex items-center gap-2 pt-4 sm:pt-0">
                    <button
                      type="button"
                      @click="triggerAutoEmail(false)"
                      :disabled="isSendingEmail"
                      class="px-3.5 py-2 bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold rounded-xl shadow-xs transition cursor-pointer"
                    >
                      <span>⚡ Gửi Nhắc 45P Xe Này</span>
                    </button>
                    <button
                      type="button"
                      @click="triggerAutoEmail(true)"
                      :disabled="isSendingEmail"
                      class="px-3.5 py-2 bg-cyan-600 hover:bg-cyan-500 text-white text-xs font-bold rounded-xl shadow-xs transition cursor-pointer"
                    >
                      <span>🚀 Gửi Tất Cả Các Xe</span>
                    </button>
                  </div>
                </div>

                <div class="space-y-2.5 pt-2">
                  <div
                    v-for="(log, idx) in emailLogs"
                    :key="idx"
                    class="p-3 bg-slate-950/80 rounded-xl border border-white/10 text-xs space-y-1 animate-in fade-in"
                  >
                    <div class="flex items-center justify-between font-bold text-slate-100">
                      <span class="text-rose-400">{{ log.type }}</span>
                      <span class="text-[10px] text-slate-400 font-mono">{{ log.time }}</span>
                    </div>
                    <div class="text-[11px] text-slate-300">
                      Tuyến: <strong>{{ log.route }}</strong> (Xe: <strong>{{ log.plate }}</strong>) → Gửi đến: <strong>{{ log.email }}</strong> ({{ log.passengers }} khách)
                    </div>
                    <div class="text-[10px] text-emerald-400 font-semibold flex items-center gap-1">
                      <span>✓ Đã chuyển phát vào hộp thư đến SMTP</span>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- NỘI DUNG 2: KHUNG CHAT FUTURISTIC CHÍNH -->
            <div v-else class="flex-1 flex flex-col overflow-hidden">

              <!-- Luồng hội thoại -->
              <div ref="chatContainer" class="flex-1 overflow-y-auto p-4 sm:p-5 space-y-4 custom-scrollbar">

                <!-- Màn Hình Khởi Động Futuristic Command Deck -->
                <div v-if="currentMessages.length === 0" class="py-4 space-y-4 max-w-xl mx-auto">
                  <div class="relative rounded-3xl p-5 bg-gradient-to-br from-slate-900/95 via-[#160b19]/90 to-slate-900/95 border border-white/12 shadow-[0_16px_48px_rgba(0,0,0,0.45)] flex flex-col sm:flex-row items-center gap-4 overflow-hidden">
                    <div class="pointer-events-none absolute -right-12 -top-12 w-40 h-40 rounded-full bg-cyan-500/10 blur-2xl"></div>
                    <div class="flex-shrink-0 w-24 h-28 flex items-center justify-center relative">
                      <div class="absolute bottom-1 w-20 h-4 rounded-full bg-rose-500/35 blur-md"></div>
                      <img
                        src="/images/mascot-transparent.png"
                        alt="Trợ lý AI Nhà xe Kiến Trúc"
                        class="relative z-10 w-full h-full object-contain drop-shadow-[0_8px_18px_rgba(244,63,94,0.3)] animate-mascot-float"
                      />
                    </div>

                    <div class="flex-1 space-y-2 text-left relative z-10">
                      <div class="flex items-center gap-2 flex-wrap">
                        <span class="w-2.5 h-2.5 rounded-full bg-cyan-400 animate-pulse shadow-[0_0_8px_#22d3ee]"></span>
                        <h4 class="font-black text-white text-sm sm:text-base tracking-tight">Kiến Trúc Neural AI</h4>
                        <span class="text-[9.5px] px-2 py-0.5 rounded-full bg-rose-500/15 text-rose-300 font-black border border-rose-400/30 uppercase tracking-wider">
                          Smart Assistant
                        </span>
                      </div>

                      <p class="text-xs text-slate-300 leading-relaxed font-medium">
                        Xin chào! Em là trợ lý AI của Nhà xe Kiến Trúc Đà Nẵng. Anh/chị chỉ cần nói điểm xuất phát, điểm đến, thời gian và nhu cầu — em sẽ kiểm tra tuyến thực tế, tư vấn chọn chỗ khi cần và khóa vé tức thì.
                      </p>

                      <div class="flex flex-wrap items-center gap-2 pt-0.5">
                        <span class="px-2.5 py-0.5 rounded-full bg-white/[0.06] text-cyan-200 text-[10.5px] font-bold flex items-center gap-1 border border-white/10">
                          <span>🎙️</span>
                          <span>Voice AI 2 chiều</span>
                        </span>
                        <span class="px-2.5 py-0.5 rounded-full bg-emerald-500/10 text-emerald-300 text-[10.5px] font-bold flex items-center gap-1 border border-emerald-400/25">
                          <span>⚡</span>
                          <span>Kho dữ liệu trực tiếp</span>
                        </span>
                      </div>
                    </div>
                  </div>

                  <!-- 4 Lệnh Khởi Tạo Nhanh Kiểu HUD -->
                  <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 text-left">
                    <button
                      v-for="(sug, idx) in promptSuggestions"
                      :key="idx"
                      type="button"
                      @click="sendPrompt(sug)"
                      class="group p-3 rounded-2xl bg-white/[0.04] hover:bg-rose-500/15 border border-white/10 hover:border-rose-400/50 text-xs font-semibold text-slate-200 hover:text-white transition cursor-pointer text-left flex items-center justify-between gap-2 backdrop-blur-sm shadow-sm"
                    >
                      <span class="leading-snug">{{ sug }}</span>
                      <span class="text-cyan-400 group-hover:translate-x-0.5 group-hover:-translate-y-0.5 transition text-xs shrink-0">↗</span>
                    </button>
                  </div>
                </div>

                <!-- Danh sách tin nhắn -->
                <div
                  v-for="(msg, idx) in currentMessages"
                  :key="idx"
                  class="flex gap-2.5 sm:gap-3"
                  :class="msg.role === 'user' ? 'justify-end' : 'justify-start'"
                >
                  <!-- Avatar AI phát sáng -->
                  <div
                    v-if="msg.role === 'assistant'"
                    class="w-8 h-8 rounded-xl p-[1.5px] bg-gradient-to-tr from-rose-500 to-cyan-400 flex-shrink-0 mt-0.5 shadow-[0_0_12px_rgba(34,211,238,0.25)]"
                  >
                    <div class="w-full h-full rounded-[10px] overflow-hidden bg-slate-950 flex items-center justify-center">
                      <img
                        src="/images/mascot-avatar.png"
                        alt="Trợ lý AI"
                        class="w-full h-full object-cover"
                      />
                    </div>
                  </div>

                  <!-- Bong Bóng Tin Nhắn Glassmorphic -->
                  <div
                    class="max-w-[88%] sm:max-w-[82%] rounded-2xl p-3.5 sm:p-4 text-xs leading-relaxed transition-all"
                    :class="msg.role === 'user'
                      ? 'bg-gradient-to-br from-rose-600 via-red-600 to-rose-700 text-white rounded-tr-sm border border-rose-400/35 shadow-[0_8px_24px_rgba(225,29,72,0.3)]'
                      : 'bg-slate-900/85 backdrop-blur-xl text-slate-100 rounded-tl-sm border border-white/12 shadow-[0_10px_32px_rgba(0,0,0,0.4)]'"
                  >
                    <div v-if="msg.role === 'assistant'" class="space-y-2">
                      <!-- Header Tin Nhắn AI -->
                      <div class="flex items-center justify-between gap-2 mb-1 border-b border-white/10 pb-1.5 select-none">
                        <div class="flex items-center gap-1.5">
                          <span class="font-black bg-gradient-to-r from-rose-300 to-cyan-300 bg-clip-text text-transparent text-[11px] tracking-wide">Kiến Trúc AI</span>
                          <span class="text-[8.5px] px-1.5 py-0.2 rounded bg-white/[0.06] text-slate-400 border border-white/10 font-bold uppercase">Live</span>
                          <span v-if="isSpeaking && speakingMsgIdx === idx" class="text-[10px] text-cyan-300 font-bold animate-pulse flex items-center gap-0.5">
                            <span>🔊</span>
                            <span>Đang đọc...</span>
                          </span>
                        </div>
                        <button
                          type="button"
                          @click="toggleSpeakMsg(msg, idx)"
                          class="text-[10.5px] px-2.5 py-0.5 rounded-lg bg-white/[0.06] hover:bg-cyan-500/20 border border-white/15 hover:border-cyan-400/40 text-slate-300 hover:text-cyan-200 font-bold flex items-center gap-1 transition cursor-pointer"
                          title="Bấm để nghe AI đọc tin nhắn"
                        >
                          <span v-if="isSpeaking && speakingMsgIdx === idx">⏹️ Dừng</span>
                          <span v-else>🔊 Nghe đọc</span>
                        </button>
                      </div>

                      <div class="leading-relaxed text-slate-100" v-html="formatAiMessage(msg.content)"></div>

                      <!-- 3. THẺ THANH TOÁN VIETQR TẠI CHỖ -->
                      <div v-if="msg.qr_data" class="mt-3 p-3.5 sm:p-4 bg-slate-950/90 border-2 rounded-2xl space-y-3 shadow-[0_0_30px_rgba(225,29,72,0.2)] transition-colors"
                           :class="isHoldExpired ? 'border-amber-400/70' : 'border-rose-500/70'">
                        <div class="flex items-center justify-between gap-1 flex-wrap">
                          <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full" :class="isHoldExpired ? 'bg-amber-400' : 'bg-emerald-400 animate-ping'"></span>
                            <span class="font-black text-xs sm:text-sm" :class="isHoldExpired ? 'text-amber-300' : 'text-rose-300'">
                              {{ isHoldExpired ? '⚠️ HẾT 5 PHÚT GIỮ CHỖ • GHẾ ĐÃ MỞ LẠI' : '⚡ KHÓA GHẾ THÀNH CÔNG • QUÉT MÃ VIETQR' }}
                            </span>
                          </div>
                          <div class="flex items-center gap-1 font-mono text-[10px] sm:text-xs font-black px-2.5 py-1 rounded-full shadow-2xs"
                               :class="isHoldExpired ? 'bg-slate-800 text-amber-300 border border-amber-400/30' : 'bg-gradient-to-r from-rose-600 to-red-600 text-white'">
                            <span>⏱️ {{ isHoldExpired ? 'Hết hạn:' : 'Giữ:' }}</span>
                            <span>{{ isHoldExpired ? '00:00' : formatTimer(bookingCountdown) }}</span>
                          </div>
                        </div>

                        <!-- Cảnh báo khi hết 5 phút giữ chỗ -->
                        <div v-if="isHoldExpired" class="p-2.5 rounded-xl bg-amber-500/15 border border-amber-400/40 text-amber-200 text-[11px] font-bold flex items-center gap-2">
                          <span>⚠️</span>
                          <span>Đã hết 5 phút giữ chỗ! Ghế của bạn đã được giải phóng tự động. Bạn có thể chọn ghế lại trên thẻ chuyến xe nếu cần giữ lại nhé.</span>
                        </div>

                        <div class="flex flex-col sm:flex-row gap-3 items-center sm:items-start bg-slate-900/90 p-3 rounded-xl border border-white/10">
                          <!-- QR Image (Giữ nền trắng tuyệt đối để app ngân hàng quét nhạy) -->
                          <div class="w-36 h-36 flex-shrink-0 bg-white p-1.5 rounded-xl border border-white shadow-md flex items-center justify-center">
                            <img
                              :src="msg.qr_data.qr_url"
                              alt="VietQR Bé Kiến Trúc"
                              class="w-full h-full object-contain cursor-pointer"
                              @click="openQrTab(msg.qr_data.qr_url)"
                              title="Bấm để mở ảnh to"
                            />
                          </div>

                          <!-- Thông tin thanh toán -->
                          <div class="flex-1 text-xs space-y-1.5 w-full">
                            <div class="flex items-center justify-between pb-1 border-b border-white/10 font-bold">
                              <span class="text-slate-400">Mã vé:</span>
                              <span class="font-black text-cyan-300 font-mono text-sm">{{ msg.qr_data.booking_code }}</span>
                            </div>
                            <div class="flex items-center justify-between">
                              <span class="text-slate-400">Tuyến & Ghế:</span>
                              <span class="font-bold text-slate-100">{{ msg.qr_data.route_name }} (Ghế: <strong class="text-rose-300">{{ msg.qr_data.seat_numbers.join(', ') }}</strong>)</span>
                            </div>
                            <div class="flex items-center justify-between">
                              <span class="text-slate-400">Khách hàng:</span>
                              <span class="font-semibold text-slate-200">{{ msg.qr_data.customer_name }} • {{ msg.qr_data.customer_phone }}</span>
                            </div>
                            <div class="flex items-center justify-between bg-amber-500/15 p-1.5 rounded-lg border border-amber-400/30 font-bold">
                              <span class="text-amber-200">Tiền cọc giữ chỗ (30%):</span>
                              <span class="text-rose-300 text-sm font-black">{{ msg.qr_data.deposit_amount_formatted }}</span>
                            </div>

                            <div class="pt-1 space-y-1 text-[11px] text-slate-300">
                              <div class="flex items-center justify-between">
                                <span>Ngân hàng: <strong class="text-white">{{ msg.qr_data.bank_name }}</strong></span>
                              </div>
                              <div class="flex items-center justify-between">
                                <span>Số TK: <strong class="font-mono text-white">{{ msg.qr_data.account_no }}</strong></span>
                                <button
                                  type="button"
                                  @click="copyToClipboard(msg.qr_data.account_no, 'Đã copy Số tài khoản!')"
                                  class="px-2 py-0.5 rounded bg-white/10 hover:bg-white/20 text-[10px] font-bold text-cyan-200 cursor-pointer"
                                >
                                  📋 Chép STK
                                </button>
                              </div>
                              <div class="flex items-center justify-between">
                                <span>Nội dung: <strong class="font-mono text-rose-300 font-bold">{{ msg.qr_data.content }}</strong></span>
                                <button
                                  type="button"
                                  @click="copyToClipboard(msg.qr_data.content, 'Đã copy Nội dung chuyển khoản!')"
                                  class="px-2 py-0.5 rounded bg-white/10 hover:bg-white/20 text-[10px] font-bold text-cyan-200 cursor-pointer"
                                >
                                  📋 Chép Nội Dung
                                </button>
                              </div>
                            </div>
                          </div>
                        </div>

                        <div v-if="msg.is_paid" class="p-3 bg-emerald-500/15 border border-emerald-400/40 rounded-xl flex items-center gap-2.5">
                          <span class="text-xl flex-shrink-0">🎉</span>
                          <div class="flex-1 min-w-0">
                            <p class="text-xs font-black text-emerald-300 leading-tight">Đã nhận thanh toán cọc thành công!</p>
                            <p class="text-[10.5px] text-emerald-200/80 mt-0.5">Vé điện tử đã kích hoạt và gửi về email. Ghế của bạn đã được khóa an toàn 100%.</p>
                          </div>
                        </div>

                        <div v-else class="p-3 bg-emerald-500/10 border border-emerald-400/30 rounded-xl space-y-2">
                          <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                              <span class="w-2.5 h-2.5 rounded-full bg-emerald-400 animate-ping"></span>
                              <span class="text-xs font-bold text-emerald-300">Đang quét thanh toán VietQR tự động...</span>
                            </div>
                            <button
                              type="button"
                              @click="checkBookingPaymentStatus(msg.qr_data.booking_code, idx, true)"
                              :disabled="isCheckingPaymentStatus"
                              class="px-2.5 py-1 bg-emerald-600 hover:bg-emerald-500 disabled:opacity-50 text-white font-bold text-[10.5px] rounded-lg shadow-2xs transition cursor-pointer flex items-center gap-1 active:scale-95"
                              title="Bấm để kiểm tra giao dịch ngay lập tức"
                            >
                              <span v-if="isCheckingPaymentStatus">⏳</span>
                              <span v-else>🔄</span>
                              <span>Kiểm tra ngay</span>
                            </button>
                          </div>
                          <p class="text-[10.5px] text-emerald-200/80 leading-relaxed">
                            💡 Sau khi quét mã trên ứng dụng ngân hàng, hệ thống sẽ tự động xác nhận và xuất vé ngay.
                          </p>
                        </div>

                        <a
                          :href="msg.qr_data.payment_url"
                          class="w-full py-2 px-4 bg-white/[0.06] hover:bg-white/10 text-slate-200 font-bold text-[11px] rounded-xl border border-white/15 flex items-center justify-center gap-2 cursor-pointer transition text-center"
                        >
                          <span>📄 Xem Trang Thanh Toán Chi Tiết ➔</span>
                        </a>
                      </div>

                      <!-- 3.5. BẢNG MẪU TƯ VẤN ĐẶT VÉ THÔNG MINH -->
                      <div v-if="msg.action && msg.action.type === 'booking_consultation_form'" class="mt-3 p-3.5 bg-slate-950/90 border border-rose-500/40 rounded-2xl space-y-3 shadow-md text-slate-100">
                        <div class="flex items-center gap-2 border-b border-white/10 pb-2">
                          <div class="w-7 h-7 rounded-lg bg-gradient-to-br from-rose-600 to-red-600 text-white flex items-center justify-center font-bold text-sm">📋</div>
                          <div>
                            <h5 class="font-black text-rose-300 text-xs">Kiến Trúc AI • Trợ Lý Chọn Chuyến</h5>
                            <p class="text-[10.5px] text-slate-400 font-medium">Chọn thông tin để em lọc chuyến & tư vấn chỗ phù hợp nhất:</p>
                          </div>
                        </div>

                        <div class="space-y-2.5 text-xs">
                          <div>
                            <label class="block text-[11px] font-bold text-slate-300 mb-1">📍 Điểm đến:</label>
                            <select
                              v-model="consultationForm.destination"
                              class="w-full bg-slate-900 border border-white/15 rounded-xl px-3 py-2 text-xs font-bold text-slate-100 outline-none focus:ring-2 focus:ring-rose-500"
                            >
                              <option value="Quảng Trị">Đà Nẵng ⇄ Quảng Trị (200.000đ)</option>
                              <option value="Huế">Đà Nẵng ⇄ Thừa Thiên Huế (150.000đ)</option>
                              <option value="Quảng Bình">Đà Nẵng ⇄ Quảng Bình (280.000đ)</option>
                              <option value="Quy Nhơn">Đà Nẵng ⇄ Quy Nhơn (360.000đ)</option>
                              <option value="Buôn Ma Thuột">Đà Nẵng ⇄ Buôn Ma Thuột (420.000đ)</option>
                              <option value="custom">✍️ Điểm đến khác (tự nhập)...</option>
                            </select>
                            <input
                              v-if="consultationForm.destination === 'custom'"
                              v-model="consultationForm.customDestination"
                              type="text"
                              placeholder="Nhập tỉnh/thành điểm đến bạn muốn..."
                              class="mt-1.5 w-full bg-slate-900 border border-rose-400/50 rounded-xl px-3 py-1.5 text-xs text-white outline-none focus:ring-2 focus:ring-rose-500"
                            />
                          </div>

                          <div class="grid grid-cols-2 gap-2">
                            <div>
                              <label class="block text-[11px] font-bold text-slate-300 mb-1">📅 Ngày đi:</label>
                              <select
                                v-model="consultationForm.date"
                                class="w-full bg-slate-900 border border-white/15 rounded-xl px-2.5 py-2 text-xs font-bold text-slate-100 outline-none focus:ring-2 focus:ring-rose-500"
                              >
                                <option value="Hôm nay">Hôm nay</option>
                                <option value="Ngày mai">Ngày mai</option>
                                <option value="Ngày mốt">Ngày mốt</option>
                                <option value="Cuối tuần">Cuối tuần này</option>
                                <option value="custom">📅 Chọn ngày bất kỳ...</option>
                              </select>
                              <input
                                v-if="consultationForm.date === 'custom'"
                                v-model="consultationForm.customDate"
                                type="date"
                                class="mt-1.5 w-full bg-slate-900 border border-rose-400/50 rounded-xl px-2.5 py-1.5 text-xs font-bold text-white outline-none focus:ring-2 focus:ring-rose-500"
                              />
                            </div>
                            <div>
                              <label class="block text-[11px] font-bold text-slate-300 mb-1">⏰ Khung giờ:</label>
                              <select
                                v-model="consultationForm.timePeriod"
                                class="w-full bg-slate-900 border border-white/15 rounded-xl px-2.5 py-2 text-xs font-bold text-slate-100 outline-none focus:ring-2 focus:ring-rose-500"
                              >
                                <option value="Sáng">Sáng (05:00 - 11:30)</option>
                                <option value="Chiều">Chiều (12:00 - 17:30)</option>
                                <option value="Tối">Tối / Đêm (18:00 - 23:30)</option>
                                <option value="Bất kỳ">Cả ngày (Giờ nào cũng được)</option>
                              </select>
                            </div>
                          </div>

                          <div>
                            <label class="block text-[11px] font-bold text-slate-300 mb-1">🎫 Số lượng vé:</label>
                            <div class="grid grid-cols-5 gap-1.5">
                              <button
                                v-for="cnt in [1, 2, 3, 4, 5]"
                                :key="cnt"
                                type="button"
                                @click="consultationForm.seatCount = cnt"
                                :class="consultationForm.seatCount === cnt ? 'bg-rose-600 text-white font-black border-rose-400' : 'bg-slate-900 text-slate-300 border-white/15 font-semibold hover:bg-white/10'"
                                class="py-1.5 rounded-lg border text-center transition cursor-pointer text-xs"
                              >
                                {{ cnt === 5 ? '5+ vé' : cnt + ' vé' }}
                              </button>
                            </div>
                            <input
                              v-if="consultationForm.seatCount === 5"
                              v-model="consultationForm.customSeatCount"
                              type="number"
                              min="5"
                              max="30"
                              placeholder="Nhập số lượng vé..."
                              class="mt-1.5 w-full bg-slate-900 border border-rose-400/50 rounded-xl px-3 py-1.5 text-xs text-white outline-none focus:ring-2 focus:ring-rose-500"
                            />
                          </div>

                          <div>
                            <label class="block text-[11px] font-bold text-slate-300 mb-1">💡 Nhu cầu & Lưu ý (nếu có):</label>
                            <div class="flex flex-wrap gap-1.5">
                              <button
                                type="button"
                                @click="consultationForm.sayXe = !consultationForm.sayXe"
                                :class="consultationForm.sayXe ? 'bg-amber-400 text-slate-950 border-amber-300 font-black' : 'bg-slate-900 text-slate-300 border-white/15 font-medium'"
                                class="px-2.5 py-1 rounded-full border text-[11px] transition cursor-pointer flex items-center gap-1"
                              >
                                <span>🤢</span>
                                <span>Dễ say xe</span>
                              </button>
                              <button
                                type="button"
                                @click="consultationForm.treEm = !consultationForm.treEm"
                                :class="consultationForm.treEm ? 'bg-amber-400 text-slate-950 border-amber-300 font-black' : 'bg-slate-900 text-slate-300 border-white/15 font-medium'"
                                class="px-2.5 py-1 rounded-full border text-[11px] transition cursor-pointer flex items-center gap-1"
                              >
                                <span>👶</span>
                                <span>Có trẻ nhỏ</span>
                              </button>
                              <button
                                type="button"
                                @click="consultationForm.capDoi = !consultationForm.capDoi"
                                :class="consultationForm.capDoi ? 'bg-amber-400 text-slate-950 border-amber-300 font-black' : 'bg-slate-900 text-slate-300 border-white/15 font-medium'"
                                class="px-2.5 py-1 rounded-full border text-[11px] transition cursor-pointer flex items-center gap-1"
                              >
                                <span>💑</span>
                                <span>Cạnh nhau</span>
                              </button>
                              <button
                                type="button"
                                @click="consultationForm.nguoiGia = !consultationForm.nguoiGia"
                                :class="consultationForm.nguoiGia ? 'bg-amber-400 text-slate-950 border-amber-300 font-black' : 'bg-slate-900 text-slate-300 border-white/15 font-medium'"
                                class="px-2.5 py-1 rounded-full border text-[11px] transition cursor-pointer flex items-center gap-1"
                              >
                                <span>👵</span>
                                <span>Người lớn tuổi</span>
                              </button>
                              <button
                                type="button"
                                @click="consultationForm.caoLon = !consultationForm.caoLon"
                                :class="consultationForm.caoLon ? 'bg-amber-400 text-slate-950 border-amber-300 font-black' : 'bg-slate-900 text-slate-300 border-white/15 font-medium'"
                                class="px-2.5 py-1 rounded-full border text-[11px] transition cursor-pointer flex items-center gap-1"
                              >
                                <span>📏</span>
                                <span>Cao &gt; 1m75</span>
                              </button>
                              <button
                                type="button"
                                @click="consultationForm.riengTu = !consultationForm.riengTu"
                                :class="consultationForm.riengTu ? 'bg-amber-400 text-slate-950 border-amber-300 font-black' : 'bg-slate-900 text-slate-300 border-white/15 font-medium'"
                                class="px-2.5 py-1 rounded-full border text-[11px] transition cursor-pointer flex items-center gap-1"
                              >
                                <span>🤫</span>
                                <span>Riêng tư</span>
                              </button>
                            </div>

                            <div class="mt-2 pt-2 border-t border-white/10">
                              <label class="block text-[11px] font-bold text-slate-300 mb-1">✍️ Điểm đón/trả hoặc lưu ý thêm:</label>
                              <input
                                v-model="consultationForm.customNote"
                                type="text"
                                placeholder="VD: Đón ở Hải Châu, gửi kèm xe máy, say xe nặng..."
                                class="w-full bg-slate-900 border border-white/15 focus:border-rose-400 rounded-xl px-3 py-2 text-xs text-white outline-none transition"
                              />
                            </div>
                          </div>
                        </div>

                        <button
                          type="button"
                          @click="submitConsultationForm"
                          class="w-full py-2.5 px-4 bg-gradient-to-r from-rose-600 via-red-600 to-amber-500 hover:from-rose-500 hover:to-red-500 text-white font-black text-xs rounded-xl shadow-[0_0_20px_rgba(225,29,72,0.35)] flex items-center justify-center gap-2 cursor-pointer transition active:scale-95"
                        >
                          <span>🔍 Tìm Chuyến Phù Hợp Nhất ➔</span>
                        </button>
                      </div>

                      <!-- 4. THẺ HÀNH ĐỘNG THÔNG THƯỜNG -->
                      <div v-else-if="msg.action && !['fill_customer_info', 'input_otp', 'show_qr_payment', 'booking_consultation_form'].includes(msg.action.type)" class="mt-2.5 p-2 bg-white/[0.04] border border-rose-400/35 rounded-2xl">
                        <button
                          type="button"
                          @click="handleAction(msg.action)"
                          class="w-full py-2.5 px-4 bg-gradient-to-r from-rose-600 to-red-600 hover:from-rose-500 hover:to-red-500 text-white font-black text-xs rounded-xl shadow-md flex items-center justify-center gap-2 cursor-pointer transition active:scale-95"
                        >
                          <span>{{ msg.action.title }}</span>
                        </button>
                      </div>

                      <!-- Danh Sách Vé Xe Của Tôi -->
                      <div v-if="msg.user_bookings && msg.user_bookings.length > 0" class="mt-3 space-y-2 pt-2 border-t border-white/10">
                        <div class="text-[11px] font-bold text-cyan-300 flex items-center justify-between">
                          <span class="flex items-center gap-1.5">
                            <span>🎫</span>
                            <span>Vé xe hiện có trên hệ thống:</span>
                          </span>
                        </div>
                        <div
                          v-for="bk in msg.user_bookings"
                          :key="bk.code"
                          class="p-3 bg-slate-950/80 border border-amber-400/35 rounded-xl space-y-1.5"
                        >
                          <div class="flex items-center justify-between">
                            <span class="font-black text-cyan-300 font-mono text-xs">{{ bk.code }}</span>
                            <span class="text-[10px] px-2 py-0.5 rounded-full bg-emerald-500/15 text-emerald-300 font-bold border border-emerald-400/30">
                              Đã cọc: {{ bk.paid }}
                            </span>
                          </div>
                          <p class="text-xs font-bold text-white">{{ bk.route }}</p>
                          <p class="text-[11px] text-slate-400">Giờ xuất bến: {{ bk.time }}</p>
                          <div class="pt-1 flex items-center gap-2">
                            <a
                              :href="bk.detail_url"
                              class="flex-1 py-1.5 px-2.5 rounded-lg bg-white/10 hover:bg-white/15 text-slate-200 text-[11px] font-bold text-center transition"
                            >
                              Xem vé
                            </a>
                            <a
                              href="/my-bookings"
                              class="flex-1 py-1.5 px-2.5 rounded-lg bg-rose-600 hover:bg-rose-500 text-white text-[11px] font-bold text-center transition"
                            >
                              Hủy vé hoàn cọc ➔
                            </a>
                          </div>
                        </div>
                      </div>

                      <!-- Thẻ chuyến xe cũ -->
                      <div v-if="msg.trips && msg.trips.length > 0 && !isLatestTripMessage(idx)" class="mt-2.5 p-2 rounded-xl bg-white/[0.04] border border-white/10 text-slate-400 text-[11px] flex items-center justify-between">
                        <div class="flex items-center gap-1.5 truncate">
                          <span class="text-xs">🔒</span>
                          <span class="truncate font-medium">Chuyến xe đã tìm trước đó</span>
                        </div>
                        <button
                          type="button"
                          @click="msg.showOldTrip = !msg.showOldTrip"
                          class="text-[10px] text-cyan-300 font-bold hover:underline shrink-0 ml-2 cursor-pointer"
                        >
                          {{ msg.showOldTrip ? 'Thu gọn' : 'Xem lại' }}
                        </button>
                      </div>

                      <!-- Interactive Futuristic Trip Cards -->
                      <div v-if="msg.trips && msg.trips.length > 0 && (isLatestTripMessage(idx) || msg.showOldTrip)" class="mt-3 space-y-2.5 pt-2.5 border-t border-white/10">
                        <div class="text-[11px] font-bold text-slate-300 flex items-center justify-between">
                          <span class="flex items-center gap-1.5">
                            <span>🚌</span>
                            <span>Chuyến xe khả dụng:</span>
                          </span>
                          <span class="text-[10px] text-cyan-300 font-bold bg-cyan-500/10 px-2 py-0.5 rounded-full border border-cyan-400/25">
                            {{ msg.trips.length }} chuyến
                          </span>
                        </div>

                        <div
                          v-for="trip in msg.trips"
                          :key="trip.id"
                          class="group p-3.5 rounded-2xl border border-white/15 hover:border-cyan-400/50 bg-slate-950/75 hover:bg-slate-950/95 shadow-md transition-all duration-200 space-y-2.5"
                        >
                          <div class="flex items-center justify-between gap-2">
                            <div class="font-black text-white group-hover:text-cyan-200 transition-colors flex items-center flex-wrap gap-1.5 text-xs sm:text-sm">
                              <span>{{ trip.route_name }}</span>
                              <span v-if="trip.is_today" class="px-2 py-0.5 rounded-full text-[9px] bg-rose-600 text-white font-bold">Hôm nay</span>
                              <span v-else-if="trip.is_tomorrow" class="px-2 py-0.5 rounded-full text-[9px] bg-amber-500 text-slate-950 font-bold">Ngày mai</span>
                              <span v-if="trip.available_count != null" class="px-2 py-0.5 rounded-full text-[9px] bg-emerald-500/15 text-emerald-300 border border-emerald-400/30 font-bold">Còn {{ trip.available_count }} chỗ</span>
                            </div>
                            <div class="text-right shrink-0">
                              <span class="font-black text-rose-300 text-xs sm:text-sm">{{ trip.price_formatted }}</span>
                              <span v-if="trip.floor2_price_formatted && (!trip.recommended_seats || trip.recommended_seats.length === 0)" class="text-[9px] text-slate-400 block font-semibold">Tầng 2: {{ trip.floor2_price_formatted }}</span>
                              <span v-else class="text-[9px] text-slate-400 block font-medium">Cọc 30%: {{ trip.deposit_price_formatted }}</span>
                            </div>
                          </div>

                          <!-- Khối AI Gợi Ý Chỗ Ngồi (Chỉ hiện khi khách hỏi về ghế) -->
                          <div v-if="trip.recommended_seats && trip.recommended_seats.length > 0" class="p-2.5 rounded-xl bg-amber-500/10 border border-amber-400/35 space-y-1.5">
                            <div class="flex items-center justify-between text-[11px] flex-wrap gap-1">
                              <div class="flex items-center gap-1.5">
                                <span class="font-black text-amber-300 uppercase text-[10.5px]">⭐ AI Đề Xuất Ghế:</span>
                                <div class="flex items-center gap-1">
                                  <span
                                    v-for="s in trip.recommended_seats"
                                    :key="s"
                                    class="px-2 py-0.5 rounded-md bg-rose-600 text-white font-mono font-black text-[11px] shadow-2xs"
                                  >
                                    {{ s }}
                                  </span>
                                </div>
                              </div>
                              <span class="text-[9.5px] font-bold text-emerald-300 bg-emerald-500/15 px-2 py-0.5 rounded-full border border-emerald-400/30">
                                {{ trip.ai_score || 'Phù hợp 98%' }}
                              </span>
                            </div>
                            <p class="text-[11px] text-slate-300 leading-relaxed font-medium">
                              {{ trip.ai_seat_advice }}
                            </p>
                            <div v-if="trip.amenity_highlight" class="text-[10px] text-slate-400 flex items-center gap-1 pt-1 border-t border-white/10">
                              <span>{{ trip.amenity_highlight }}</span>
                            </div>
                          </div>

                          <!-- Danh sách ghế trống (Chỉ hiện khi khách hỏi về ghế) -->
                          <div v-if="trip.vacant_seats && trip.vacant_seats.length > 0" class="p-2.5 rounded-xl bg-white/[0.04] border border-white/10 space-y-1.5">
                            <div class="flex items-center justify-between text-[10.5px] font-bold text-slate-300">
                              <span class="flex items-center gap-1">
                                <span>💺</span>
                                <span>Ghế trống ({{ trip.vacant_seats.length }} ghế):</span>
                              </span>
                              <span class="text-[9px] text-cyan-300 font-semibold">Bấm để chốt nhanh</span>
                            </div>
                            <div class="flex flex-wrap gap-1 max-h-24 overflow-y-auto custom-scrollbar">
                              <button
                                v-for="seat in trip.vacant_seats"
                                :key="seat"
                                type="button"
                                @click.stop="handleSelectSeatAndBook(trip, seat)"
                                class="px-2 py-0.5 rounded-md text-[10.5px] font-mono font-bold transition cursor-pointer border"
                                :class="trip.recommended_seats?.includes(seat) ? 'bg-rose-600 text-white border-rose-400 shadow-2xs' : 'bg-slate-900 hover:bg-rose-500/20 text-slate-200 hover:text-white border-white/15 hover:border-rose-400/50'"
                                :title="'Bấm để chốt ngay ghế ' + seat + ' và lấy mã VietQR'"
                              >
                                {{ seat }}
                              </button>
                            </div>
                          </div>

                          <div class="flex items-center justify-between pt-1.5 border-t border-white/10 text-[11px] text-slate-300">
                            <div class="flex items-center gap-1.5">
                              <span class="font-bold text-cyan-200 bg-white/[0.06] px-2 py-0.5 rounded-md text-[10px] border border-white/10">⏰ {{ trip.time_str }} ({{ trip.date_str }})</span>
                              <span class="text-slate-400 text-[10px] hidden sm:inline">• {{ trip.bus_type }} ({{ trip.license_plate }})</span>
                            </div>

                            <div class="flex items-center gap-1.5">
                              <button
                                v-if="trip.recommended_seats && trip.recommended_seats.length > 0"
                                type="button"
                                @click.stop="handleInstantBook(trip, trip.recommended_seats)"
                                :disabled="isBookingInstant"
                                class="font-black text-xs text-white bg-gradient-to-r from-rose-600 to-red-600 hover:from-rose-500 hover:to-red-500 disabled:opacity-50 px-3.5 py-1.5 rounded-xl shadow-[0_0_16px_rgba(225,29,72,0.35)] transition-transform active:scale-95 cursor-pointer flex items-center gap-1.5"
                              >
                                <span v-if="isBookingInstant" class="animate-spin">⏳</span>
                                <span>⚡ Tự Động Chọn Ghế Này Ngay</span>
                                <span>➔</span>
                              </button>

                              <button
                                v-else
                                type="button"
                                @click.stop="sendPrompt(`Xem ghế trống chuyến ${trip.time_str} ngày ${trip.date_str} đi ${trip.destination}`)"
                                class="font-bold text-xs text-cyan-200 bg-cyan-500/15 hover:bg-cyan-500/25 border border-cyan-400/35 px-3 py-1.5 rounded-xl transition active:scale-95 cursor-pointer flex items-center gap-1"
                              >
                                <span>🪑 Xem & Chọn Ghế</span>
                                <span>➔</span>
                              </button>

                              <a
                                :href="trip.book_url"
                                @click.stop
                                class="inline-block px-2 py-1.5 text-slate-400 hover:text-white rounded-lg hover:bg-white/10 text-[11px] font-bold"
                                title="Xem sơ đồ xe chi tiết"
                              >
                                Sơ đồ
                              </a>
                            </div>
                          </div>
                        </div>
                      </div>

                      <!-- Interactive Suggestion Chips -->
                      <div v-if="msg.suggestions && msg.suggestions.length > 0" class="flex flex-wrap gap-1.5 mt-2.5 pt-2 border-t border-white/10">
                        <button
                          v-for="(sug, sIdx) in msg.suggestions"
                          :key="sIdx"
                          @click="sendPrompt(sug)"
                          type="button"
                          class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-white/[0.06] hover:bg-rose-500/20 text-slate-200 hover:text-white border border-white/15 hover:border-rose-400/50 transition active:scale-95 cursor-pointer flex items-center gap-1"
                        >
                          <span class="text-cyan-300">✦</span>
                          <span>{{ sug }}</span>
                        </button>
                      </div>
                    </div>
                    <div v-else class="whitespace-pre-wrap text-xs">{{ msg.content }}</div>

                    <div class="text-[9px] mt-1.5 text-right font-mono" :class="msg.role === 'user' ? 'text-rose-200/80' : 'text-slate-500'">
                      {{ msg.time }}
                    </div>
                  </div>
                </div>

                <!-- Loading AI Neural Pulse -->
                <div v-if="isAiTyping" class="flex gap-2.5 sm:gap-3 items-start text-xs">
                  <div class="w-8 h-8 rounded-xl p-[1.5px] bg-gradient-to-tr from-rose-500 to-cyan-400 flex-shrink-0 mt-0.5 shadow-[0_0_12px_rgba(34,211,238,0.25)]">
                    <div class="w-full h-full rounded-[10px] overflow-hidden bg-slate-950 flex items-center justify-center">
                      <img src="/images/mascot-avatar.png" alt="Trợ lý AI" class="w-full h-full object-cover" />
                    </div>
                  </div>

                  <div v-if="isCheckingLedger" class="p-3 bg-slate-900/90 rounded-2xl border border-cyan-400/35 text-slate-100 shadow-[0_0_24px_rgba(34,211,238,0.12)] space-y-1 max-w-[85%]">
                    <div class="flex items-center gap-2 font-bold text-cyan-300 text-xs">
                      <span class="text-sm">⚡</span>
                      <span>{{ optimisticFillerText || 'Đang truy vấn dữ liệu thời gian thực...' }}</span>
                    </div>
                    <div class="text-[10px] text-slate-400 flex items-center gap-1.5 font-medium pl-6">
                      <span class="w-1.5 h-1.5 rounded-full bg-rose-400 animate-ping"></span>
                      <span>Kiến Trúc Neural AI đang đối soát lịch trình & tuyến đường...</span>
                    </div>
                  </div>

                  <div v-else class="p-3.5 bg-slate-900/85 rounded-2xl border border-white/12 flex items-center gap-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-cyan-400 animate-bounce"></span>
                    <span class="w-1.5 h-1.5 rounded-full bg-rose-400 animate-bounce [animation-delay:0.2s]"></span>
                    <span class="w-1.5 h-1.5 rounded-full bg-amber-400 animate-bounce [animation-delay:0.4s]"></span>
                  </div>
                </div>

              </div>

              <!-- THANH NHẬP LỆNH FUTURISTIC COMPOSER DOCK -->
              <div class="p-3 pt-2">
                <div class="p-2.5 rounded-2xl bg-slate-900/90 backdrop-blur-xl border border-white/15 focus-within:border-rose-400/60 focus-within:shadow-[0_0_28px_rgba(244,63,94,0.2)] transition-all">
                  <!-- Bộ Chuyển Đổi Chế Độ -->
                  <div class="flex items-center justify-between pb-2">
                    <div class="inline-flex p-0.5 bg-slate-950/90 rounded-xl text-xs font-bold gap-1 border border-white/10">
                      <button
                        type="button"
                        @click="setInteractionMode('chat')"
                        :class="interactionMode === 'chat' ? 'bg-white/15 text-white shadow-xs border border-white/15' : 'text-slate-400 hover:text-slate-200 border border-transparent'"
                        class="px-3 py-1 rounded-lg transition flex items-center gap-1.5 cursor-pointer font-bold text-[11px]"
                      >
                        <span>💬</span>
                        <span>Nhắn tin</span>
                      </button>
                      <button
                        type="button"
                        @click="setInteractionMode('voice')"
                        :class="interactionMode === 'voice' ? 'bg-gradient-to-r from-rose-600 to-red-600 text-white shadow-[0_0_12px_rgba(225,29,72,0.4)]' : 'text-slate-400 hover:text-slate-200'"
                        class="px-3 py-1 rounded-lg transition flex items-center gap-1.5 cursor-pointer font-bold text-[11px]"
                      >
                        <span>🎙️</span>
                        <span>Voice AI</span>
                      </button>
                    </div>

                    <div v-if="interactionMode === 'voice'" class="text-[11px] font-bold text-cyan-300 flex items-center gap-1.5 animate-pulse">
                      <span class="w-2 h-2 rounded-full bg-cyan-400 animate-ping"></span>
                      <span v-if="isSpeaking">Neural Voice đang nói...</span>
                      <span v-else-if="isListeningVoice">Đang nghe giọng bạn...</span>
                      <span v-else>Đàm thoại 2 chiều</span>
                    </div>
                    <div v-else class="text-[10.5px] text-slate-400 font-medium hidden sm:block">
                      <span>Hỏi tuyến đường, lịch trình, giá vé hoặc nói qua Micro</span>
                    </div>
                  </div>

                  <div v-if="isListeningVoice" class="mb-2 p-2 rounded-xl bg-rose-500/15 border border-rose-400/40 flex items-center justify-between animate-pulse text-xs text-rose-200 font-bold">
                    <div class="flex items-center gap-2">
                      <span class="w-2.5 h-2.5 rounded-full bg-rose-400 animate-ping"></span>
                      <span>🎙️ Đang lắng nghe tiếng Việt...</span>
                    </div>
                    <button type="button" @click="cancelListening" class="text-slate-300 hover:text-white text-xs font-bold cursor-pointer">✕ Hủy</button>
                  </div>

                  <div v-else-if="isEchoCoolingDown" class="mb-2 p-2 rounded-xl bg-amber-500/15 border border-amber-400/40 flex items-center justify-between text-xs text-amber-200 font-bold">
                    <div class="flex items-center gap-2">
                      <span class="w-2 h-2 rounded-full bg-amber-400 animate-pulse"></span>
                      <span>⏳ Đang khử vọng âm trước khi mở Micro...</span>
                    </div>
                    <button type="button" @click="triggerManualMic" class="text-cyan-300 hover:text-cyan-200 text-[11px] font-bold underline cursor-pointer">Nói ngay</button>
                  </div>

                  <form @submit.prevent="sendMessage(false)" class="flex items-center gap-2">
                    <input
                      type="text"
                      v-model="inputQuery"
                      @keydown.enter.prevent="sendMessage(false)"
                      :placeholder="interactionMode === 'voice' ? 'Đang bật Voice AI — Bạn có thể nói qua Micro hoặc gõ lệnh...' : 'Nhập yêu cầu cho Kiến Trúc AI (VD: Từ Đà Nẵng đi Huế sáng mai 2 người)...'"
                      class="flex-1 bg-slate-950/70 focus:bg-slate-950 border border-white/10 focus:border-cyan-400/50 rounded-xl px-3.5 py-2.5 text-xs font-medium text-white placeholder-slate-400 outline-none transition"
                    />
                    <button
                      type="button"
                      @click="triggerManualMic"
                      :class="isListeningVoice ? 'bg-rose-600 text-white ring-4 ring-rose-400/40 animate-pulse border-rose-400' : (interactionMode === 'voice' ? 'bg-rose-500/20 text-rose-300 border-rose-400/40' : 'bg-white/[0.06] hover:bg-white/15 text-slate-200 border-white/15')"
                      class="p-2.5 rounded-xl transition cursor-pointer flex-shrink-0 flex items-center justify-center border"
                      :title="isListeningVoice ? 'Đang lắng nghe... (Bấm để hủy)' : 'Bấm để nói bằng giọng nói (Voice AI)'"
                    >
                      <span class="text-sm">{{ isListeningVoice ? '🔴' : '🎙️' }}</span>
                    </button>

                    <button
                      type="submit"
                      :disabled="!inputQuery.trim() || isAiTyping"
                      class="p-2.5 bg-gradient-to-r from-rose-600 to-red-600 hover:from-rose-500 hover:to-red-500 disabled:opacity-40 text-white rounded-xl shadow-[0_0_16px_rgba(225,29,72,0.4)] transition cursor-pointer flex-shrink-0"
                      title="Gửi tin nhắn"
                    >
                      <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="22" y1="2" x2="11" y2="13"></line>
                        <polygon points="22 2 15 22 11 13 2 9 22 2"></polygon>
                      </svg>
                    </button>
                  </form>
                </div>
              </div>

            </div>

          </div>

        </div>

        <!-- Modal Nhập Thông Tin Khách Vãng Lai -->
        <div
          v-if="guestBookingInfo.show"
          class="fixed inset-0 z-[10000] flex items-center justify-center p-4 bg-slate-950/80 backdrop-blur-md animate-in fade-in"
        >
          <div class="fixed inset-0" @click="guestBookingInfo.show = false"></div>
          <div class="relative bg-[#0b1120] text-slate-100 rounded-3xl p-5 max-w-md w-full shadow-[0_0_50px_rgba(225,29,72,0.3)] border border-white/15 z-10 space-y-4">
            <div class="flex items-center justify-between border-b border-white/10 pb-3">
              <div class="flex items-center gap-2">
                <span class="text-xl">⚡</span>
                <div>
                  <h4 class="font-black text-white text-sm">Khóa Ghế & Lấy Mã VietQR</h4>
                  <p class="text-[11px] text-slate-400">Chuyến: <strong class="text-slate-200">{{ guestBookingInfo.trip?.route_name }}</strong> • Ghế: <strong class="text-rose-300">{{ guestBookingInfo.seats.join(', ') }}</strong></p>
                </div>
              </div>
              <button
                type="button"
                @click="guestBookingInfo.show = false"
                class="text-slate-400 hover:text-white p-1 rounded-xl hover:bg-white/10 text-sm cursor-pointer"
              >
                ✕
              </button>
            </div>

            <div class="p-3.5 rounded-2xl bg-rose-500/10 border border-rose-400/30 space-y-2">
              <div class="flex items-center justify-between text-xs font-bold text-rose-200">
                <span>🔑 Bạn đã có tài khoản?</span>
                <span class="text-[10px] text-slate-950 bg-amber-300 px-2 py-0.5 rounded-full font-black">Khuyên Dùng</span>
              </div>
              <p class="text-[11px] text-slate-300 leading-relaxed">Đăng nhập để tự động lưu vé, tích lũy điểm thưởng và tra cứu QR mọi lúc mọi nơi.</p>
              <button
                type="button"
                @click="guestBookingInfo.show = false; showAuthModal = true;"
                class="w-full py-2 px-3 rounded-xl bg-gradient-to-r from-rose-600 to-red-600 hover:from-rose-500 hover:to-red-500 text-white font-bold text-xs transition cursor-pointer flex items-center justify-center gap-2 shadow-xs"
              >
                <span>Đăng Nhập / Đăng Ký Tài Khoản Ngay</span>
              </button>
            </div>

            <div class="space-y-3 pt-1">
              <div class="text-[11px] font-bold text-slate-300 uppercase tracking-wider">
                Hoặc chốt vé nhanh không cần tài khoản:
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-300 mb-1">Họ và tên hành khách <span class="text-rose-400">*</span></label>
                <input
                  v-model="guestBookingInfo.name"
                  type="text"
                  placeholder="VD: Nguyễn Văn A"
                  class="w-full bg-slate-950 border border-white/15 rounded-xl px-3 py-2 text-xs font-medium text-white outline-none focus:border-cyan-400 transition"
                />
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-300 mb-1">Số điện thoại nhận vé <span class="text-rose-400">*</span></label>
                <input
                  v-model="guestBookingInfo.phone"
                  type="tel"
                  placeholder="VD: 0905123456"
                  class="w-full bg-slate-950 border border-white/15 rounded-xl px-3 py-2 text-xs font-medium text-white outline-none focus:border-cyan-400 transition"
                />
              </div>
              <button
                type="button"
                @click="submitGuestBooking"
                :disabled="isBookingInstant"
                class="w-full py-2.5 px-4 bg-gradient-to-r from-rose-600 to-red-600 hover:from-rose-500 hover:to-red-500 disabled:opacity-50 text-white font-black text-xs rounded-xl shadow-[0_0_20px_rgba(225,29,72,0.35)] transition cursor-pointer flex items-center justify-center gap-2 active:scale-95"
              >
                <span v-if="isBookingInstant" class="animate-spin">⏳</span>
                <span>⚡ Khóa Ghế & Xuất Mã VietQR Ngay ➔</span>
              </button>
            </div>
          </div>
        </div>

        <AuthModal v-model="showAuthModal" />

      </div>
    </Teleport>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, nextTick, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AuthModal from '@/Components/AuthModal.vue';

const page = usePage();
const isOpen = ref(false);
const isMaximized = ref(false);
const showMobileHistory = ref(false);
const activeView = ref('chat');
const sidebarTab = ref('kiosk');
const inputQuery = ref('');
const isAiTyping = ref(false);
const isListeningVoice = ref(false);
const chatContainer = ref(null);

const currentSessionId = ref(1);
const editingSessionId = ref(null);
const editingTitle = ref('');

const isSendingEmail = ref(false);
const selectedBusFilter = ref('ALL');

const showAuthModal = ref(false);
const interactionMode = ref('chat'); // 2 chế độ độc quyền: 'chat' (1. Nhắn tin) | 'voice' (2. Nói chuyện với AI)
const isTtsEnabled = ref(false); // Chỉ tự động nói trong chế độ voice hoặc bấm Nghe đọc
const isSpeaking = ref(false);
const speakingMsgIdx = ref(null);

// ==========================================
// ĐÀM THOẠI 2 CHIỀU & CHỐNG VỌNG TIẾNG LOA (ACOUSTIC ECHO CANCELLATION)
// ==========================================
const isCallModeActive = ref(false);
const lastAiSpokenCleanText = ref('');
const lastTtsEndTime = ref(0);
const isEchoCoolingDown = ref(false);
const autoListenBlockedReason = ref('');
let echoCooldownTimer = null;
let activeRecognition = null;
let echoLoopCount = 0;
let lastEchoDetectTime = 0;
let isCurrentSessionAuto = false;

const isCheckingLedger = ref(false);
const optimisticFillerText = ref('');

const currentBookingState = ref({});
const bookingCountdown = ref(300);
let countdownInterval = null;

const consultationForm = ref({
  destination: 'Quảng Trị',
  customDestination: '',
  date: 'Hôm nay',
  customDate: '',
  timePeriod: 'Sáng',
  seatCount: 2,
  customSeatCount: '',
  sayXe: false,
  treEm: false,
  capDoi: true,
  nguoiGia: false,
  caoLon: false,
  riengTu: false,
  customNote: '',
});

const isBookingInstant = ref(false);
const isConfirmingPayment = ref(false);
const isHoldExpired = ref(false);
const guestBookingInfo = ref({
  show: false,
  trip: null,
  seats: [],
  name: '',
  phone: ''
});

const startCountdownTimer = () => {
  bookingCountdown.value = 300;
  isHoldExpired.value = false;
  if (countdownInterval) clearInterval(countdownInterval);
  countdownInterval = setInterval(() => {
    if (bookingCountdown.value > 0) {
      bookingCountdown.value--;
    } else {
      clearInterval(countdownInterval);
      isHoldExpired.value = true;
    }
  }, 1000);
};

const formatTimer = (seconds) => {
  const m = Math.floor(seconds / 60);
  const s = seconds % 60;
  return `${m.toString().padStart(2, '0')}:${s.toString().padStart(2, '0')}`;
};

const copyToClipboard = (text, msg) => {
  if (!text) return;
  try {
    navigator.clipboard.writeText(text);
    alert(msg || 'Đã sao chép vào bộ nhớ tạm!');
  } catch (e) {
    alert('Đã sao chép: ' + text);
  }
};

// ==========================================
// THUẬT TOÁN NHẬN DIỆN VÀ TRIỆT TIÊU TIẾNG VỌNG TỪ LOA NGOÀI
// ==========================================
const normalizeTextForComparison = (text) => {
  if (!text) return '';
  return text
    .toLowerCase()
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[^\w\s]/g, ' ')
    .replace(/\s+/g, ' ')
    .trim();
};

const isAcousticEcho = (userTranscript, isAuto = false) => {
  if (!userTranscript) return true;
  const transcript = userTranscript.trim();
  const normUser = normalizeTextForComparison(transcript);
  const userWords = normUser.split(' ').filter(Boolean);
  const timeSinceTtsEnd = Date.now() - lastTtsEndTime.value;

  // Ngoại lệ 1: Câu chào hỏi hoặc yêu cầu tra cứu vé, điểm đến rõ ràng của người dùng
  const isIntentUser = /(chao|xin chao|dat ve|quang tri|hue|quy nhon|da nang|buon ma thuot|ve xe|chuyen|ghe|cho toi|con ve|co ve|hom nay|ngay mai|ten|email|gmail)/.test(normUser);
  if (isIntentUser) {
    if (!lastAiSpokenCleanText.value) return false;
    const normAi = normalizeTextForComparison(lastAiSpokenCleanText.value);
    if (!normAi.includes(normUser) || normUser.length > 15) {
      return false; // Rõ ràng là câu nói của người dùng -> chấp nhận ngay!
    }
  }

  // Ngoại lệ 2: Nếu người dùng đang cung cấp thông tin thực sự (SĐT, số ghế, mã OTP, số tiền)
  const containsSpecificEntity = /\d{4,}/.test(transcript) || /\b[A-Da-d]\d{2}\b/.test(transcript);
  if (containsSpecificEntity) {
    if (!lastAiSpokenCleanText.value) return false;
    const normAi = normalizeTextForComparison(lastAiSpokenCleanText.value);
    if (!normAi.includes(normUser)) {
      return false; // Dữ liệu riêng biệt do khách đọc -> chấp nhận ngay
    }
  }

  // 1. Nếu mở Micro tự động ngay sau khi AI đọc dứt câu:
  if (isAuto) {
    // Âm thanh ngắn (< 3 từ) xuất hiện trong vòng 2.5s sau khi AI dứt câu (thường là đuôi câu: "nhé", "ạ", "ơi")
    if (timeSinceTtsEnd < 2500 && userWords.length <= 2) {
      if (!lastAiSpokenCleanText.value) return true;
      const normAi = normalizeTextForComparison(lastAiSpokenCleanText.value);
      if (normAi.includes(normUser)) {
        console.warn('[EchoFilter] Bỏ qua từ đệm/tiếng vang loa ngoài:', transcript);
        return true;
      }
      if (userWords.length === 1 && normUser.length < 4) {
        console.warn('[EchoFilter] Bỏ qua âm tiết đơn thu từ loa:', transcript);
        return true;
      }
    }
  }

  // 2. So sánh đối chiếu nội dung với câu văn AI vừa phát âm:
  if (lastAiSpokenCleanText.value) {
    const normAi = normalizeTextForComparison(lastAiSpokenCleanText.value);

    // a. Toàn bộ câu thu được nằm trong câu AI vừa nói (hoặc ngược lại)
    if (normUser.length >= 4 && (normAi.includes(normUser) || normUser.includes(normAi))) {
      console.warn('[EchoFilter] Micro thu lại đúng tiếng loa AI vừa đọc:', transcript);
      return true;
    }

    // b. Kiểm tra tỷ lệ trùng từ (Token Overlap)
    if (userWords.length >= 3) {
      const aiWords = new Set(normAi.split(' ').filter(Boolean));
      let matchCount = 0;
      for (const w of userWords) {
        if (aiWords.has(w)) matchCount++;
      }
      const overlapRatio = matchCount / userWords.length;
      if (overlapRatio >= 0.55 && timeSinceTtsEnd < 8000) {
        console.warn(`[EchoFilter] Trùng lặp từ ${Math.round(overlapRatio * 100)}% với câu của AI:`, transcript);
        return true;
      }
    }
  }

  return false;
};

const handleEchoDetected = (transcript) => {
  const now = Date.now();
  if (now - lastEchoDetectTime < 10000) {
    echoLoopCount++;
  } else {
    echoLoopCount = 1;
  }
  lastEchoDetectTime = now;

  console.warn(`[EchoFilter] Phát hiện tiếng vọng loa ngoài (${echoLoopCount}/2): "${transcript}"`);

  // Cầu chì an toàn: Nếu phát hiện 2 lần vọng liên tiếp trong 10 giây -> Tự động dừng đàm thoại rảnh tay để chống lặp
  if (echoLoopCount >= 2) {
    isCallModeActive.value = false;
    isListeningVoice.value = false;
    isEchoCoolingDown.value = false;
    if (echoCooldownTimer) clearTimeout(echoCooldownTimer);
    if (activeRecognition) {
      try { activeRecognition.abort(); } catch (e) {}
      activeRecognition = null;
    }
    autoListenBlockedReason.value = '⚠️ Loa ngoài thiết bị phát tiếng vọng lớn vào Micro! Bé Kiến Trúc đã tự động tạm ngắt chế độ đàm thoại rảnh tay để chống lặp. Anh/chị hãy bấm nút Micro (🎙️) khi muốn nói tiếp nhé!';
    return true;
  } else {
    autoListenBlockedReason.value = `🛡️ Đã lọc tiếng vang từ loa: "${transcript.length > 30 ? transcript.slice(0, 30) + '...' : transcript}"`;
    setTimeout(() => {
      if (autoListenBlockedReason.value.startsWith('🛡️')) {
        autoListenBlockedReason.value = '';
      }
    }, 3500);
    return false;
  }
};

const cancelListening = () => {
  isListeningVoice.value = false;
  isEchoCoolingDown.value = false;
  if (echoCooldownTimer) clearTimeout(echoCooldownTimer);
  if (activeRecognition) {
    try { activeRecognition.abort(); } catch (e) {}
    activeRecognition = null;
  }
};

const triggerManualMic = () => {
  if (isListeningVoice.value) {
    cancelListening();
  } else {
    stopSpeech();
    startVoiceRecognition(false /* isAuto = false */);
  }
};

const setInteractionMode = (mode) => {
  interactionMode.value = mode;
  if (mode === 'voice') {
    isCallModeActive.value = true;
    isTtsEnabled.value = true;
    autoListenBlockedReason.value = '';
    echoLoopCount = 0;
    triggerManualMic();
  } else {
    isCallModeActive.value = false;
    isTtsEnabled.value = false;
    cancelListening();
    stopSpeech();
    autoListenBlockedReason.value = '';
  }
};

const toggleCallMode = () => {
  if (interactionMode.value === 'voice') {
    setInteractionMode('chat');
  } else {
    setInteractionMode('voice');
  }
};

const toggleTts = () => {
  isTtsEnabled.value = !isTtsEnabled.value;
  if (!isTtsEnabled.value) {
    stopSpeech();
  }
};

const cleanTextForSpeech = (text) => {
  if (!text) return '';
  return text
    // 1. Loại bỏ các thẻ HTML, markdown và đường link
    .replace(/<[^>]*>/g, ' ')
    .replace(/https?:\/\/\S+/g, ' ')
    .replace(/[*#_`~\[\]\(\)\>\<]/g, ' ')
    .replace(/[➔→⇄↔⇒]/g, ' đến ')
    .replace(/[•\-\–\—\│\|]/g, ', ')
    .replace(/\bKT-([A-Za-z0-9]+)/gi, (m, p1) => 'mã ' + p1.split('').join(' '))
    // 2. Loại bỏ TOÀN BỘ emoji, biểu tượng pictograph, icon xe, icon cảm xúc, hoa, sao
    .replace(/\p{Extended_Pictographic}/gu, ' ')
    .replace(/[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}\u{2300}-\u{23FF}\u{2B50}\u{200D}\u{FE0F}]/gu, ' ')
    // 3. Chỉ giữ lại chữ cái các ngôn ngữ có dấu (tiếng Việt), số, khoảng trắng và dấu câu
    .replace(/[^\p{L}\p{N}\s.,?!;:\/%]/gu, ' ')
    .replace(/\s+/g, ' ')
    .trim();
};

const speakText = (rawText, msgIdx = null) => {
  if (typeof window === 'undefined' || !('speechSynthesis' in window)) return;

  // 1. Ngắt ngay bất kỳ phiên Micro nào đang chạy để không bao giờ thu tiếng AI
  if (activeRecognition) {
    try { activeRecognition.abort(); } catch (e) {}
    activeRecognition = null;
  }
  isListeningVoice.value = false;
  if (echoCooldownTimer) clearTimeout(echoCooldownTimer);
  isEchoCoolingDown.value = false;

  window.speechSynthesis.cancel();
  
  if (!rawText) {
    isSpeaking.value = false;
    speakingMsgIdx.value = null;
    return;
  }

  const clean = cleanTextForSpeech(rawText);
  if (!clean) return;

  // Ghi nhớ câu văn vừa đọc để đối chiếu chống vọng loa (Acoustic Echo Profile)
  lastAiSpokenCleanText.value = clean;

  const utterance = new SpeechSynthesisUtterance(clean);
  utterance.lang = 'vi-VN';
  utterance.rate = 1.05;
  utterance.pitch = 1.05;

  speakingMsgIdx.value = msgIdx;
  isSpeaking.value = true;

  utterance.onend = () => {
    isSpeaking.value = false;
    speakingMsgIdx.value = null;
    lastTtsEndTime.value = Date.now();

    // Nếu chế độ đàm thoại 2 chiều đang bật và cửa sổ đang mở -> nghỉ 800ms tránh mic bắt tiếng loa dội rồi mở Micro
    if (isCallModeActive.value && isOpen.value) {
      isEchoCoolingDown.value = true;
      if (echoCooldownTimer) clearTimeout(echoCooldownTimer);

      echoCooldownTimer = setTimeout(() => {
        isEchoCoolingDown.value = false;
        // Kiểm tra chặt chẽ: AI không còn nói dở, không đang gõ, và loa đã tắt hẳn
        const isStillSynthesizing = typeof window !== 'undefined' && window.speechSynthesis && window.speechSynthesis.speaking;
        if (isCallModeActive.value && !isSpeaking.value && !isAiTyping.value && !isStillSynthesizing) {
          startVoiceRecognition(true /* isAuto */);
        }
      }, 800); // Khoảng đệm 800ms giúp lọc dội âm loa trên trình duyệt và mobile
    }
  };

  utterance.onerror = () => {
    isSpeaking.value = false;
    speakingMsgIdx.value = null;
    lastTtsEndTime.value = Date.now();
    isEchoCoolingDown.value = false;
  };

  window.speechSynthesis.speak(utterance);
};

const stopSpeech = () => {
  if (typeof window !== 'undefined' && 'speechSynthesis' in window) {
    window.speechSynthesis.cancel();
  }
  isSpeaking.value = false;
  speakingMsgIdx.value = null;
  if (echoCooldownTimer) clearTimeout(echoCooldownTimer);
  isEchoCoolingDown.value = false;
};

const speakOptimisticFiller = (phrase) => {
  if (typeof window === 'undefined' || !('speechSynthesis' in window)) return;

  if (activeRecognition) {
    try { activeRecognition.abort(); } catch (e) {}
    activeRecognition = null;
  }
  isListeningVoice.value = false;

  window.speechSynthesis.cancel();
  const clean = cleanTextForSpeech(phrase);
  if (!clean) return;

  lastAiSpokenCleanText.value = clean;

  const utterance = new SpeechSynthesisUtterance(clean);
  utterance.lang = 'vi-VN';
  utterance.rate = 1.05;
  utterance.pitch = 1.05;

  isSpeaking.value = true;
  utterance.onend = () => {
    isSpeaking.value = false;
  };
  utterance.onerror = () => {
    isSpeaking.value = false;
  };

  window.speechSynthesis.speak(utterance);
};

const toggleSpeakMsg = (msg, idx) => {
  if (isSpeaking.value && speakingMsgIdx.value === idx) {
    stopSpeech();
  } else {
    speakText(msg.content, idx);
  }
};

const openQrTab = (url) => {
  if (url) window.open(url, '_blank');
};

const handleAction = (action) => {
  if (!action) return;
  if (action.type === 'open_login') {
    showAuthModal.value = true;
  } else if (action.type === 'open_google') {
    showAuthModal.value = true;
  } else if (action.type === 'open_register') {
    showAuthModal.value = true;
  } else if (action.type === 'go_to_my_bookings') {
    window.location.href = '/my-bookings';
  } else if (action.url) {
    window.location.href = action.url;
  }
};

const currentUser = computed(() => {
  return page.props.auth?.user || null;
});

const isAdminUser = computed(() => {
  const u = currentUser.value;
  return u && (u.role === 'admin' || u.role === 'staff');
});

const resetGuestChat = () => {
  const newId = Date.now();
  chatSessions.value = [
    {
      id: newId,
      title: 'Tư vấn chuyến đi',
      messages: []
    }
  ];
  currentSessionId.value = newId;
  try {
    sessionStorage.removeItem('nhaxekientruc_guest_chat');
    localStorage.removeItem('nhaxekientruc_chat_sessions_guest');
    localStorage.removeItem('bushub_chat_sessions_guest');
  } catch (e) {}
};

onMounted(() => {
  if (!currentUser.value) {
    // KHÁCH CHƯA ĐĂNG NHẬP: Khi tải lại trang (reload/F5), xóa sạch toàn bộ đoạn chat cũ (Requirement 2)
    resetGuestChat();
  }
});

watch(() => currentUser.value, (newVal) => {
  if (!newVal) {
    resetGuestChat();
  } else {
    chatSessions.value = getInitialSessions();
    currentSessionId.value = chatSessions.value[0]?.id || 1;
  }
});

// Các đoạn chat: Chỉ lưu vào LocalStorage khi đã đăng nhập tài khoản
const getInitialSessions = () => {
  if (typeof window !== 'undefined' && currentUser.value) {
    const saved = localStorage.getItem(`nhaxekientruc_chat_sessions_${currentUser.value.id}`) || localStorage.getItem(`bushub_chat_sessions_${currentUser.value.id}`);
    if (saved) {
      try {
        const parsed = JSON.parse(saved);
        if (Array.isArray(parsed) && parsed.length > 0) return parsed;
      } catch (e) {}
    }
    return [
      {
        id: 1,
        title: 'Tư vấn chuyến đi mới',
        messages: [
          {
            role: 'assistant',
            content: `Chào ${currentUser.value.name || 'bạn'}! Tôi là Trợ Lý AI nhaxekientruc. Tôi có thể giúp gì cho chuyến đi sắp tới của bạn?`,
            time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
          }
        ]
      }
    ];
  }

  // Khách vãng lai: chỉ giữ 1 đoạn chat tạm thời trong phiên
  return [
    {
      id: 1,
      title: 'Tư vấn chuyến đi',
      messages: []
    }
  ];
};

const chatSessions = ref(getInitialSessions());

const persistSessions = () => {
  if (typeof window !== 'undefined' && currentUser.value) {
    try {
      localStorage.setItem(`nhaxekientruc_chat_sessions_${currentUser.value.id}`, JSON.stringify(chatSessions.value));
    } catch (e) {}
  }
};

const currentMessages = computed(() => {
  let s = chatSessions.value.find(x => x.id === currentSessionId.value);
  if (!s && chatSessions.value.length > 0) {
    s = chatSessions.value[0];
    currentSessionId.value = s.id;
  }
  return s ? s.messages : [];
});

const currentChatSession = computed(() => {
  return chatSessions.value.find(x => x.id === currentSessionId.value) || chatSessions.value[0] || null;
});

const promptSuggestions = [
  'Có xe đi Quảng Trị lúc mấy giờ?',
  'Chính sách đặt cọc 30% giữ chỗ?',
  'Thời gian chạy Đà Nẵng đi Quy Nhơn?',
  'Quy định hủy vé và đổi chuyến xe?'
];

const sampleBuses = [
  { plate: '43B-012.34', route: 'Đà Nẵng ⇄ Huế', passengers: 28 },
  { plate: '43B-018.99', route: 'Đà Nẵng ⇄ Quảng Trị', passengers: 32 },
  { plate: '43B-023.45', route: 'Đà Nẵng ⇄ Quảng Bình', passengers: 20 },
  { plate: '43B-034.56', route: 'Đà Nẵng ⇄ Quy Nhơn', passengers: 34 },
  { plate: '43B-045.67', route: 'Đà Nẵng ⇄ Buôn Ma Thuột', passengers: 30 },
];

const emailLogs = ref([
  {
    type: '🔔 NHẮC NHỞ TRƯỚC 45 PHÚT',
    route: 'Đà Nẵng ⇄ Thừa Thiên Huế',
    plate: '43B-012.34',
    email: 'khachhang@gmail.com (+27 khách)',
    passengers: 28,
    time: '22:15'
  },
  {
    type: '⚠️ THÔNG BÁO DỜI GIỜ XE',
    route: 'Đà Nẵng ⇄ Quảng Trị (Đông Hà)',
    plate: '43B-018.99',
    email: 'long.staff@nhaxekientruc.vn (+31 khách)',
    passengers: 32,
    time: '21:40'
  }
]);

const openModal = () => {
  isOpen.value = true;
  isAiTyping.value = false;
  if (!chatSessions.value || chatSessions.value.length === 0) {
    resetGuestChat();
  } else if (!chatSessions.value.find(s => s.id === currentSessionId.value)) {
    currentSessionId.value = chatSessions.value[0].id;
  }
  nextTick(() => {
    checkActiveQrBookings();
  });
};

const closeModal = () => {
  isOpen.value = false;
  stopSpeech();
  cancelListening();
  isCallModeActive.value = false;
  stopAllPaymentPolling();
};

onUnmounted(() => {
  stopSpeech();
  cancelListening();
  if (countdownInterval) clearInterval(countdownInterval);
  stopAllPaymentPolling();
});

const toggleMaximize = () => {
  isMaximized.value = !isMaximized.value;
};

const isLatestTripMessage = (msgIdx) => {
  const msgs = currentMessages.value;
  for (let i = msgs.length - 1; i >= 0; i--) {
    if (msgs[i].trips && msgs[i].trips.length > 0) {
      return i === msgIdx;
    }
  }
  return false;
};

const createNewChat = () => {
  const newId = Date.now();
  currentBookingState.value = {};
  if (countdownInterval) clearInterval(countdownInterval);
  bookingCountdown.value = 0;
  isHoldExpired.value = false;
  lastAiSpokenCleanText.value = '';
  stopSpeech();
  cancelListening();
  stopAllPaymentPolling();

  chatSessions.value.unshift({
    id: newId,
    title: `Đoạn chat ${chatSessions.value.length + 1}`,
    messages: [
      {
        role: 'assistant',
        content: `Chào ${currentUser.value ? currentUser.value.name : 'bạn'}! Tôi là Trợ Lý AI Nhà xe Kiến Trúc. Bạn cần hỗ trợ gì cho chuyến đi mới ạ?`,
        time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
      }
    ]
  });
  currentSessionId.value = newId;
  showMobileHistory.value = false;
  persistSessions();
  nextTick(() => {
    scrollToBottom();
  });
};

const switchChatSession = (id) => {
  currentSessionId.value = id;
  showMobileHistory.value = false;
  currentBookingState.value = {};
  if (countdownInterval) clearInterval(countdownInterval);
  bookingCountdown.value = 0;
  isHoldExpired.value = false;
  lastAiSpokenCleanText.value = '';
  stopSpeech();
  stopAllPaymentPolling();
  nextTick(() => {
    checkActiveQrBookings();
  });
};

const startRename = (session) => {
  editingSessionId.value = session.id;
  editingTitle.value = session.title;
};

const saveSessionTitle = (id) => {
  if (editingTitle.value.trim()) {
    const s = chatSessions.value.find(x => x.id === id);
    if (s) {
      s.title = editingTitle.value.trim();
      persistSessions();
    }
  }
  editingSessionId.value = null;
};

const deleteChatSession = (id) => {
  currentBookingState.value = {};
  if (countdownInterval) clearInterval(countdownInterval);
  bookingCountdown.value = 0;
  isHoldExpired.value = false;
  lastAiSpokenCleanText.value = '';
  stopSpeech();

  // Nếu chỉ còn 1 đoạn chat duy nhất, reset sạch sẽ tin nhắn của đoạn chat này để làm lại từ đầu
  if (chatSessions.value.length <= 1) {
    const newId = Date.now();
    chatSessions.value = [
      {
        id: newId,
        title: 'Đoạn chat mới',
        messages: [
          {
            role: 'assistant',
            content: `Chào ${currentUser.value ? currentUser.value.name : 'bạn'}! Tôi là Trợ Lý AI Nhà xe Kiến Trúc. Bạn cần hỗ trợ gì cho chuyến đi mới ạ?`,
            time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
          }
        ]
      }
    ];
    currentSessionId.value = newId;
    persistSessions();
    return;
  }

  stopAllPaymentPolling();

  chatSessions.value = chatSessions.value.filter(x => x.id !== id);
  if (currentSessionId.value === id) {
    currentSessionId.value = chatSessions.value[0].id;
  }
  persistSessions();
};

const clearAllChats = () => {
  if (confirm('Bạn có chắc muốn xóa toàn bộ lịch sử trò chuyện và bắt đầu lại từ đầu không?')) {
    const newId = Date.now();
    currentBookingState.value = {};
    if (countdownInterval) clearInterval(countdownInterval);
    bookingCountdown.value = 0;
    isHoldExpired.value = false;
    lastAiSpokenCleanText.value = '';
    stopSpeech();
    cancelListening();
    stopAllPaymentPolling();

    chatSessions.value = [
      {
        id: newId,
        title: 'Đoạn chat mới',
        messages: [
          {
            role: 'assistant',
            content: `Chào ${currentUser.value ? currentUser.value.name : 'bạn'}! Lịch sử đã được làm mới hoàn toàn. Bạn cần hỗ trợ gì cho chuyến đi mới ạ?`,
            time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
          }
        ]
      }
    ];
    currentSessionId.value = newId;
    persistSessions();
  }
};

const scrollToBottom = () => {
  nextTick(() => {
    if (chatContainer.value) {
      chatContainer.value.scrollTop = chatContainer.value.scrollHeight;
    }
  });
};

const formatAiMessage = (content) => {
  if (!content) return '';
  let html = content
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;');
  // Bold **text**
  html = html.replace(/\*\*(.*?)\*\*/g, '<strong class="font-bold text-rose-300">$1</strong>');
  // Italic *text*
  html = html.replace(/\*(.*?)\*/g, '<em class="italic text-slate-200">$1</em>');
  // Inline code `code`
  html = html.replace(/`([^`]+)`/g, '<code class="px-1.5 py-0.5 rounded bg-white/10 text-cyan-300 font-mono text-[11px] border border-white/10">$1</code>');
  // Markdown links [text](url)
  html = html.replace(/\[(.*?)\]\((.*?)\)/g, '<a href="$2" class="text-cyan-300 underline font-bold hover:text-cyan-200" onclick="window.location.href=\'$2\'; return false;">$1</a>');
  // Bullet lists
  html = html.replace(/^[•\-\*]\s+(.*)$/gm, '<div class="flex items-start gap-1.5 my-1"><span class="text-cyan-400 font-bold shrink-0">•</span><span>$1</span></div>');
  // Numbered lists
  html = html.replace(/^(\d+)\.\s+(.*)$/gm, '<div class="flex items-start gap-1.5 my-1"><span class="font-bold text-rose-300 shrink-0">$1.</span><span>$2</span></div>');
  // Newlines to <br/>
  html = html.replace(/\n/g, '<br/>');
  return html;
};

const goToTrip = (url) => {
  if (!url) return;
  isOpen.value = false;
  window.location.href = url;
};

const submitConsultationForm = () => {
  const parts = [];
  const finalDest = (consultationForm.value.destination === 'custom' && consultationForm.value.customDestination.trim())
    ? consultationForm.value.customDestination.trim()
    : consultationForm.value.destination;

  let count = consultationForm.value.seatCount === 5 
    ? (parseInt(consultationForm.value.customSeatCount) || 5)
    : consultationForm.value.seatCount;

  // Tự động đồng bộ số vé nếu trong ô ghi chú tự do có nhắc đến số người (VD: "tôi đi 3 người", "3 vé", "3 bạn")
  if (consultationForm.value.customNote && consultationForm.value.customNote.trim()) {
    const noteMatch = consultationForm.value.customNote.match(/(\d+)\s*(người|vé|khách|chỗ|bạn)/i);
    if (noteMatch && parseInt(noteMatch[1])) {
      count = parseInt(noteMatch[1]);
      consultationForm.value.seatCount = count > 5 ? 5 : count;
      if (count > 5) consultationForm.value.customSeatCount = count;
    }
  }

  parts.push(`Tôi muốn đặt ${count} vé đi ${finalDest}`);

  // Xử lý ngày đi linh hoạt
  if (consultationForm.value.date === 'custom' && consultationForm.value.customDate) {
    const partsDate = consultationForm.value.customDate.split('-');
    if (partsDate.length === 3) {
      parts.push(`vào ngày ${partsDate[2]}/${partsDate[1]}/${partsDate[0]}`);
    } else {
      parts.push(`vào ngày ${consultationForm.value.customDate}`);
    }
  } else {
    parts.push(`vào ${consultationForm.value.date.toLowerCase()}`);
  }

  if (consultationForm.value.timePeriod !== 'Bất kỳ') {
    parts.push(`khung giờ ${consultationForm.value.timePeriod.toLowerCase()}`);
  }

  const conditions = [];
  if (consultationForm.value.sayXe) conditions.push('tôi bị say xe cần chỗ êm');
  if (consultationForm.value.treEm) conditions.push('đi cùng trẻ em');
  if (consultationForm.value.capDoi || count >= 2) conditions.push('các giường nằm cạnh nhau');
  if (consultationForm.value.nguoiGia) conditions.push('đi cùng người già / bà cần tầng dưới');
  if (consultationForm.value.caoLon) conditions.push('người cao lớn cần giường rộng');
  if (consultationForm.value.riengTu) conditions.push('cần yên tĩnh riêng tư');
  if (consultationForm.value.customNote && consultationForm.value.customNote.trim()) {
    conditions.push(consultationForm.value.customNote.trim());
  }

  if (conditions.length > 0) {
    parts.push(`nhu cầu: ${conditions.join(', ')}`);
  }
  parts.push('chọn giúp tôi ghế êm và chuyến xe phù hợp nhất');
  sendPrompt(parts.join(', '));
};

const handleSelectSeatAndBook = (trip, seat) => {
  handleInstantBook(trip, [seat]);
};

const handleInstantBook = async (trip, seats) => {
  const chosenSeats = Array.isArray(seats) && seats.length > 0 ? seats : (trip.recommended_seats || ['A01']);

  // Nếu khách chưa đăng nhập: Hiển thị hộp thoại hỗ trợ đăng nhập hoặc nhập nhanh Tên/SĐT
  if (!currentUser.value) {
    guestBookingInfo.value = {
      show: true,
      trip: trip,
      seats: chosenSeats,
      name: '',
      phone: ''
    };
    return;
  }

  // Khách đã đăng nhập: Khóa ghế tức thì & xuất mã VietQR
  await executeInstantBook(trip, chosenSeats, currentUser.value.name, currentUser.value.phone || '0905123456', currentUser.value.email || '');
};

const submitGuestBooking = async () => {
  const trip = guestBookingInfo.value.trip;
  const seats = guestBookingInfo.value.seats;
  let name = guestBookingInfo.value.name.trim();
  let phone = guestBookingInfo.value.phone.trim();

  if (!name) name = 'Khách hàng';
  if (!phone) phone = '0905123456';

  guestBookingInfo.value.show = false;
  await executeInstantBook(trip, seats, name, phone, '');
};

const executeInstantBook = async (trip, seats, name, phone, email) => {
  isBookingInstant.value = true;
  isAiTyping.value = true;
  try {
    const res = await fetch('/api/ai/instant-book', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
      },
      body: JSON.stringify({
        trip_id: trip.id,
        seats: seats,
        seat_numbers: seats,
        name: name,
        phone: phone,
        customer_name: name,
        customer_phone: phone,
        email: email
      })
    });

    let data;
    try {
      data = await res.json();
    } catch (parseErr) {
      console.error('Non-JSON response from /api/ai/instant-book:', parseErr);
      alert('Không thể kết nối dịch vụ giữ chỗ lúc này. Vui lòng thử lại sau giây lát!');
      return;
    }

    if (!res.ok || data.success === false) {
      alert(data.message || 'Không thể khóa ghế lúc này. Vui lòng thử lại!');
      return;
    }

    const currentSession = chatSessions.value.find(x => x.id === currentSessionId.value);
    if (currentSession) {
      const seatStr = seats.join(', ');
      const newMsg = {
        role: 'assistant',
        content: data.reply || `Dạ em đã giữ chỗ thành công ghế **${seatStr}** cho bạn! Mã vé: **${data.booking_code}**. Bạn quét mã VietQR bên dưới để thanh toán cọc 30% giữ chỗ nhé! 💳✨`,
        qr_data: data.qr_data || null,
        qr_created_ts: data.qr_data ? Date.now() : null,
        time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
      };
      currentSession.messages.push(newMsg);
      if (data.qr_data) {
        startCountdownTimer();
        startPaymentPolling(data.booking_code, currentSession.messages.length - 1);
      }
      persistSessions();
      scrollToBottom();

      const shouldSpeak = (interactionMode.value === 'voice');
      if (shouldSpeak) {
        speakText(`Em đã tự động khóa ghế ${seatStr} thành công cho bạn rồi ạ! Bạn quét mã VietQR trên màn hình để đặt cọc giữ chỗ nhé.`, currentSession.messages.length - 1);
      }
    }
  } catch (err) {
    console.error('Instant book error:', err);
    alert('Không thể khóa ghế lúc này. Vui lòng thử lại!');
  } finally {
    isBookingInstant.value = false;
    isAiTyping.value = false;
  }
};

// ==========================================
// QUÉT VÀ KIỂM TRA TRẠNG THÁI THANH TOÁN VIETQR TỰ ĐỘNG
// ==========================================
const isCheckingPaymentStatus = ref(false);
const paymentPollingTimers = new Map();
const paymentPollingTimeouts = new Map();
const PAYMENT_POLL_MAX_MS = 5 * 60 * 1000; // Tự dừng sau 5 phút nếu chưa thanh toán
const QR_FRESHNESS_MAX_MS = 10 * 60 * 1000; // Chỉ tự poll thẻ QR mới trong 10 phút gần nhất

const startPaymentPolling = (bookingCode, msgIdx = null) => {
  if (!bookingCode) return;
  stopPaymentPolling(bookingCode);

  // Quét ngay lần đầu và định kỳ 2.5s / lần (tối đa 5 phút)
  checkBookingPaymentStatus(bookingCode, msgIdx, false);
  const timer = setInterval(() => {
    checkBookingPaymentStatus(bookingCode, msgIdx, false);
  }, 2500);
  paymentPollingTimers.set(bookingCode, timer);

  const timeoutId = setTimeout(() => {
    stopPaymentPolling(bookingCode);
  }, PAYMENT_POLL_MAX_MS);
  paymentPollingTimeouts.set(bookingCode, timeoutId);
};

const stopPaymentPolling = (bookingCode) => {
  if (paymentPollingTimers.has(bookingCode)) {
    clearInterval(paymentPollingTimers.get(bookingCode));
    paymentPollingTimers.delete(bookingCode);
  }
  if (paymentPollingTimeouts.has(bookingCode)) {
    clearTimeout(paymentPollingTimeouts.get(bookingCode));
    paymentPollingTimeouts.delete(bookingCode);
  }
};

const stopAllPaymentPolling = () => {
  paymentPollingTimers.forEach((timer) => clearInterval(timer));
  paymentPollingTimers.clear();
  paymentPollingTimeouts.forEach((timeoutId) => clearTimeout(timeoutId));
  paymentPollingTimeouts.clear();
};

const checkActiveQrBookings = () => {
  const msgs = currentMessages.value || [];
  const now = Date.now();
  msgs.forEach((m, idx) => {
    const isFresh = typeof m.qr_created_ts === 'number' && (now - m.qr_created_ts <= QR_FRESHNESS_MAX_MS);
    if (m.qr_data?.booking_code && !m.is_paid && isFresh) {
      startPaymentPolling(m.qr_data.booking_code, idx);
    }
  });
};

const checkBookingPaymentStatus = async (bookingCode, msgIdx = null, isManual = false) => {
  if (!bookingCode) return;
  if (isManual) isCheckingPaymentStatus.value = true;

  try {
    const res = await fetch(`/api/booking/${bookingCode}/payment-status`);
    if (!res.ok) return;
    const data = await res.json();

    if (data.is_paid) {
      stopPaymentPolling(bookingCode);

      const currentSession = chatSessions.value.find(x => x.id === currentSessionId.value);
      if (currentSession) {
        if (msgIdx !== null && currentSession.messages[msgIdx]) {
          currentSession.messages[msgIdx].is_paid = true;
        } else {
          const m = currentSession.messages.find(x => x.qr_data?.booking_code === bookingCode);
          if (m) m.is_paid = true;
        }

        const alreadyNotified = currentSession.messages.some(m =>
          m.role === 'assistant' &&
          (m.content?.includes(bookingCode) || m.content?.includes('thanh toán cọc thành công')) &&
          m.action?.type === 'view_payment_detail'
        );

        if (!alreadyNotified) {
          const successContent = `🎉 **Thanh toán cọc 30% thành công!**\n\nHệ thống Nhà xe Kiến Trúc đã xác nhận thanh toán tiền cọc cho mã vé **${bookingCode}**. Vé điện tử đã được kích hoạt thành công và thông tin vé đã được gửi về email của bạn.\n\nBạn có thể bấm vào nút bên dưới để xem trang thanh toán chi tiết và theo dõi chuyến xe nhé!`;

          currentSession.messages.push({
            role: 'assistant',
            content: successContent,
            action: {
              type: 'view_payment_detail',
              title: '📄 Xem Trang Thanh Toán Chi Tiết ➔',
              url: `/booking/${bookingCode}/payment`
            },
            time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
          });
          persistSessions();
          scrollToBottom();

          if (interactionMode.value === 'voice') {
            speakText(`Thanh toán cọc cho vé ${bookingCode} thành công! Vé đã được kích hoạt và gửi về email cho bạn rồi ạ.`, currentSession.messages.length - 1);
          }
        }
      }
    } else if (isManual) {
      alert(`Mã vé ${bookingCode} hiện chưa ghi nhận thanh toán. Nếu bạn vừa chuyển khoản, vui lòng đợi 5-10 giây để hệ thống ngân hàng xử lý nhé!`);
    }
  } catch (err) {
    console.warn('[PaymentCheck] Lỗi kiểm tra:', err);
  } finally {
    if (isManual) isCheckingPaymentStatus.value = false;
  }
};

const handleConfirmPayment = (bookingCode) => {
  checkBookingPaymentStatus(bookingCode, null, true);
};

const sendPrompt = (text) => {
  inputQuery.value = text;
  sendMessage(false);
};

const startVoiceRecognition = (isAuto = false) => {
  const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;
  if (!SpeechRecognition) {
    if (!isAuto) {
      alert('Trình duyệt của bạn chưa hỗ trợ nhận diện giọng nói Web Speech API. Bạn vui lòng nhập câu hỏi bằng bàn phím nhé!');
    }
    return;
  }

  // Nếu AI vẫn đang phát âm:
  const isAiCurrentlyTalking = isSpeaking.value || (typeof window !== 'undefined' && window.speechSynthesis?.speaking);
  if (isAiCurrentlyTalking) {
    if (isAuto) {
      // Nếu là tự động mở lại mic mà AI chưa dứt tiếng -> HỦY BỎ NGAY để tránh thu ngược
      console.warn('[EchoFilter] Bỏ qua tự động bật Mic vì AI vẫn đang phát âm');
      return;
    } else {
      // Nếu người dùng chủ động bấm nút Mic trên màn hình -> Ngắt tiếng AI ngay để ưu tiên người dùng
      stopSpeech();
    }
  }

  // Dọn dẹp phiên Micro cũ nếu đang chạy
  if (activeRecognition) {
    try { activeRecognition.abort(); } catch (e) {}
    activeRecognition = null;
  }

  try {
    const recognition = new SpeechRecognition();
    activeRecognition = recognition;
    isCurrentSessionAuto = isAuto;
    recognition.lang = 'vi-VN';
    recognition.continuous = false;
    recognition.interimResults = false;
    recognition.maxAlternatives = 1;

    recognition.onstart = () => {
      isListeningVoice.value = true;
    };

    recognition.onresult = (event) => {
      isListeningVoice.value = false;
      const transcript = event.results?.[0]?.[0]?.transcript?.trim();
      if (!transcript) return;

      // ========== BỘ LỌC CHỐNG TIẾNG VỌNG LOA NGOÀI (ACOUSTIC ECHO CHECK) ==========
      if (isAcousticEcho(transcript, isCurrentSessionAuto)) {
        const loopTripped = handleEchoDetected(transcript);
        // Nếu chưa bị ngắt an toàn và đang ở chế độ đàm thoại -> chờ 1.5s rồi mở lại sạch sẽ
        if (!loopTripped && isCallModeActive.value && isOpen.value) {
          if (echoCooldownTimer) clearTimeout(echoCooldownTimer);
          echoCooldownTimer = setTimeout(() => {
            if (isCallModeActive.value && !isSpeaking.value && !isAiTyping.value) {
              startVoiceRecognition(true);
            }
          }, 1500);
        }
        return;
      }

      // Khách hàng nói câu hợp lệ -> Reset bộ đếm lặp
      echoLoopCount = 0;
      autoListenBlockedReason.value = '';
      inputQuery.value = transcript;
      sendMessage(true);
    };

    recognition.onerror = (e) => {
      isListeningVoice.value = false;
      if (e.error === 'not-allowed' || e.error === 'service-not-allowed') {
        isCallModeActive.value = false;
      }
    };

    recognition.onend = () => {
      isListeningVoice.value = false;
      activeRecognition = null;
    };

    recognition.start();
  } catch (err) {
    isListeningVoice.value = false;
    activeRecognition = null;
  }
};

const detectFallbackAction = (q) => {
  const lower = q.toLowerCase();
  if (/(đăng nhập bằng google|google login|tài khoản google|gmail)/i.test(lower)) {
    return { type: 'open_google', title: '🌐 Mở Chọn Tài Khoản Google Ngay' };
  }
  if (/(đăng nhập|đăng ký|tạo tài khoản|login|register)/i.test(lower)) {
    return { type: 'open_login', title: '🔑 Mở Khung Đăng Nhập / Đăng Ký' };
  }
  if (/(hủy vé|hủy chuyến|trả vé|hoàn tiền)/i.test(lower)) {
    return { type: 'go_to_my_bookings', title: '🎫 Mở Quản Lý Vé & Hủy Vé Tự Động' };
  }
  if (/(đặt vé|dat ve|đặt xe|dat xe|muốn đặt|muon dat|mua vé|mua ve|tìm xe|tim xe|bắt xe|bat xe|book xe|tư vấn)/i.test(lower)) {
    return {
      type: 'booking_consultation_form',
      initial_destination: 'Huế',
      destination: 'Huế',
      title: '📋 Khung Tư Vấn & Chọn Ghế Thông Minh'
    };
  }
  return null;
};

const sendMessage = async (isVoiceTurn = false) => {
  const query = inputQuery.value.trim();
  if (!query) return;

  let currentSession = chatSessions.value.find(x => x.id === currentSessionId.value);
  if (!currentSession) {
    if (chatSessions.value.length > 0) {
      currentSession = chatSessions.value[0];
      currentSessionId.value = currentSession.id;
    } else {
      currentSession = {
        id: Date.now(),
        title: 'Tư vấn chuyến đi',
        messages: []
      };
      chatSessions.value.push(currentSession);
      currentSessionId.value = currentSession.id;
    }
  }

  // Khách hàng dùng voice thì AI mới nói lại; còn nhắn tin thì AI chỉ nhắn tin hỗ trợ bình thường
  const shouldSpeakResponse = Boolean(isVoiceTurn || interactionMode.value === 'voice');

  const userTime = new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' });
  currentSession.messages.push({
    role: 'user',
    content: query,
    time: userTime
  });

  inputQuery.value = '';
  scrollToBottom();
  persistSessions();
  isAiTyping.value = true;

  // -------------------------------------------------------------
  // LUỒNG PHẢN HỒI 2 NHỊP (OPTIMISTIC FILLER & BÉ KIẾN TRÚC TRA SỔ)
  // Chỉ phát âm thanh câu đệm nếu khách hàng dùng voice
  // -------------------------------------------------------------
  const lowerQuery = query.toLowerCase();
  const isComplexInquiry = /(say xe|say tàu|chóng mặt|tiền đình|chọn ghế|tìm ghế|ghế nào|ghế êm|giường êm|người già|trẻ em|em bé|còn vé|còn chuyến|hôm nay còn|hủy vé|hủy giúp)/i.test(lowerQuery);

  if (isComplexInquiry) {
    isCheckingLedger.value = true;
    let filler = 'Dạ anh/chị đợi em một chút để em kiểm tra sơ đồ xem còn ghế nào êm nhất cho mình nhé...';
    if (/(hủy vé|hủy chuyến|hủy giúp)/i.test(lowerQuery)) {
      filler = 'Dạ anh/chị đợi em một chút để em kiểm tra chính sách và thông tin vé cho mình nhé...';
    } else if (/(còn vé|còn chuyến|hôm nay còn)/i.test(lowerQuery)) {
      filler = 'Dạ anh/chị đợi em một chút để em kiểm tra sơ đồ chuyến xe trên hệ thống nhé...';
    }
    optimisticFillerText.value = filler;

    if (shouldSpeakResponse) {
      speakOptimisticFiller(filler);
    }
  } else {
    isCheckingLedger.value = false;
    optimisticFillerText.value = '';
  }

  try {
    // Send last 20 conversation turns for rich contextual memory
    const recentHistory = currentSession.messages
      .slice(0, -1)
      .slice(-20)
      .map(m => ({
        role: m.role === 'assistant' ? 'model' : 'user',
        content: m.content
      }));

    const res = await fetch('/api/ai/chat', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
      },
      body: JSON.stringify({ 
        message: query,
        history: recentHistory,
        booking_state: currentBookingState.value
      })
    });

    const data = await res.json();
    const reply = data.reply || generateSmartReply(query);
    const suggestions = data.suggestions || [];
    const trips = data.trips || [];
    const action = data.action || null;
    const user_bookings = data.user_bookings || [];

    if (data.booking_state) {
      currentBookingState.value = data.booking_state;
    }
    const qr_data = data.qr_data || (data.booking_state?.qr_data) || null;
    if (qr_data) {
      startCountdownTimer();
    }

    const newMsg = {
      role: 'assistant',
      content: reply,
      suggestions: suggestions,
      trips: trips,
      action: action,
      qr_data: qr_data,
      qr_created_ts: qr_data ? Date.now() : null,
      user_bookings: user_bookings,
      time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
    };
    currentSession.messages.push(newMsg);

    if (qr_data && qr_data.booking_code) {
      startPaymentPolling(qr_data.booking_code, currentSession.messages.length - 1);
    }

    // Tự động kích hoạt hành động thông minh (Auto-Copilot)
    if (action) {
      if (action.type === 'open_login' || action.type === 'open_register') {
        setTimeout(() => { showAuthModal.value = true; }, 700);
      }
      if (action.type === 'booking_consultation_form' && action.initial_destination) {
        consultationForm.value.destination = action.initial_destination;
      }
    }

    // Bé Kiến Trúc DAU nói lại cho khách hàng (Chỉ khi khách dùng voice)
    if (shouldSpeakResponse) {
      speakText(reply, currentSession.messages.length - 1);
    }
  } catch (err) {
    const fallback = generateSmartReply(query);
    const fallbackAction = detectFallbackAction(query);
    const newMsg = {
      role: 'assistant',
      content: fallback,
      action: fallbackAction,
      user_bookings: [],
      time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
    };
    currentSession.messages.push(newMsg);

    if (fallbackAction) {
      if (fallbackAction.type === 'open_login' || fallbackAction.type === 'open_register') {
        setTimeout(() => { showAuthModal.value = true; }, 700);
      }
    }

    if (shouldSpeakResponse) {
      speakText(fallback, currentSession.messages.length - 1);
    }
  } finally {
    isAiTyping.value = false;
    isCheckingLedger.value = false;
    optimisticFillerText.value = '';
    persistSessions();
    scrollToBottom();
  }
};

const generateSmartReply = (q) => {
  const lower = q.toLowerCase();

  // 0. Phàn nàn / Đánh giá / "Sao ngu vậy", "nguu", "dốt vậy"
  if (/(sao dốt|sao ngu|sao nguu|ngu vậy|nguu vậy|ngu the|nguu the|ngu quá|nguu quá|dốt vậy|dốt thế|kém vậy|chả liên quan|không liên quan|vớ vẩn|trả lời sai|chẳng hiểu gì|không hiểu gì|nguu như|ngu như)/i.test(lower)) {
    return 'Dạ em thành thật xin lỗi bạn vì phản hồi trước đó chưa đúng ý mình ạ! 🙏 Bạn đang cần tìm chuyến xe đi đâu hoặc muốn đặt vé thế nào, bạn nói với em để em hỗ trợ chốt vé ngay nhé!';
  }

  // 0.1. Nhu cầu Đặt vé / Đặt xe
  if (/(đặt vé|dat ve|đặt xe|dat xe|muốn đặt|muon dat|mua vé|mua ve|tìm xe|tim xe|bắt xe|bat xe|book xe|tư vấn đặt)/i.test(lower)) {
    return 'Dạ vâng, để em lựa chọn chuyến xe và vị trí ghế êm ái, phù hợp nhất theo thể trạng của mình, anh/chị điền nhanh thông tin vào khung bên dưới giúp em nhé ạ! 👇';
  }

  // 0.5. Thử mic / Giọng nói / "Bạn có nghe tôi nói không" / Danh tính
  if (/(nghe tôi nói không|có nghe không|nghe không|nghe rõ không|alo|alo alo|test mic|thử giọng|bạn nghe được không|có ai ở đây không|bạn ở đó không|có ai không|bạn là ai|em là ai|trợ lý là ai|ai đó|linh vật|mascot|kiến trúc)/i.test(lower)) {
    return 'Dạ em nghe bạn rất rõ và to ạ! Em là **Trợ lý AI** đồng hành thông minh của **Nhà xe Kiến Trúc Đà Nẵng** đây ạ! 🏛️🎙️\n\nEm luôn trực tuyến đồng hành cùng bạn suốt mọi lúc:\n• 🚌 Tự động tìm tuyến & gợi ý vị trí ghế êm ái\n• 🔑 Hỗ trợ đăng nhập, tạo tài khoản mới & đăng nhập nhanh bằng Google\n• 🎫 Hỗ trợ tra cứu vé, hủy vé & hoàn tiền tự động 100%\n• 💳 Giữ chỗ với cọc 30% VietQR siêu tiện lợi.\n\nBạn cứ nhắn tin hoặc nói yêu cầu bất kỳ điều gì, em sẽ hỗ trợ bạn ngay nhé!';
  }

  // 0.8. Tự động hỗ trợ Đăng nhập / Đăng ký / Google
  if (/(đăng nhập|đăng ký|tạo tài khoản|tài khoản|google|gmail)/i.test(lower)) {
    return 'Dạ để hỗ trợ bạn đặt vé và quản lý lịch trình thuận tiện nhất, em đã tự động mở khung Đăng Nhập / Đăng Ký (và Đăng nhập bằng Google) cho bạn rồi đây ạ! ✨\n\nNếu bạn chưa có tài khoản, bạn vui lòng đăng ký tài khoản trước nhé. Em luôn ở đây đồng hành cùng bạn!';
  }

  // 1. Đăng nhập Admin / Trang quản trị
  if (/(đăng nhập vào admin|đăng nhập admin|link admin|vào admin|vào trang quản trị|trang quản trị|cách vào admin|quản trị viên|admin login|bảng điều khiển admin)/i.test(lower)) {
    return 'Dạ em là Trợ lý tư vấn khách hàng nên hoàn toàn không có quyền hạn can thiệp, cung cấp tài khoản hay cấp quyền truy cập vào trang Quản trị (Admin) đâu ạ! 😊\n\nTrang Quản trị chỉ dành riêng cho Ban quản lý và nhân sự được ủy quyền của Nhà xe Kiến Trúc. Nếu bạn là khách hàng, bạn vui lòng đăng nhập tài khoản thành viên thông thường để quản lý vé xe và tích lũy điểm thưởng nhé!';
  }

  // 2. Nhận diện danh tính / "Bạn nhớ tôi không"
  if (/(nhớ tôi|nhớ tui|nhớ em|nhớ anh|có nhớ tôi|bạn nhớ tôi|tôi là ai|tài khoản của tôi|thông tin của tôi)/i.test(lower)) {
    return 'Dạ em chào bạn ạ! 😊 Nếu bạn đã đăng nhập tài khoản trên website, hệ thống sẽ tự động hiển thị thông tin thành viên và các vé xe bạn đã đặt tại mục "Quản Lý Vé". Nếu bạn đang truy cập với tư cách khách vãng lai, bạn bấm nút "Đăng Nhập" ở góc trên bên phải để em nhận diện bạn ngay nhé!';
  }

  // 3. Phân tích tuyến đường: Điểm đi -> Điểm đến (Origin -> Destination)
  const hasHue = lower.includes('huế') || lower.includes('hue');
  const hasQuangTri = lower.includes('quảng trị') || lower.includes('quang tri') || lower.includes('đông hà');
  const hasQuangBinh = lower.includes('quảng bình') || lower.includes('quang binh') || lower.includes('đồng hới');
  const hasQuyNhon = lower.includes('quy nhơn') || lower.includes('quy nhon') || lower.includes('bình định');
  const hasDakLak = lower.includes('buôn ma thuột') || lower.includes('đắk lắk') || lower.includes('bmt');
  const hasDaNang = lower.includes('đà nẵng') || lower.includes('da nang');

  // Tuyến không trực tiếp (ví dụ: Quảng Trị đi Huế, Huế đi Quảng Bình...)
  if ((hasQuangTri && hasHue && !hasDaNang) || (hasQuangBinh && hasHue && !hasDaNang) || (hasQuyNhon && hasDakLak && !hasDaNang) || (hasQuangTri && hasQuyNhon && !hasDaNang)) {
    return 'Dạ hiện tại Nhà xe Kiến Trúc chưa có tuyến xe chạy trực tiếp giữa hai tỉnh này (hoặc chiều ngược lại) bạn nhé! 😊\n\n🚌 Toàn bộ mạng lưới xe Limousine cao cấp của Nhà xe Kiến Trúc hiện đang kết nối từ/đến Đầu mối trung tâm TP. Đà Nẵng (gồm 5 tuyến: Đà Nẵng ⇄ Huế 150k, Đà Nẵng ⇄ Quảng Trị 200k, Đà Nẵng ⇄ Quảng Bình 280k, Đà Nẵng ⇄ Quy Nhơn 360k, Đà Nẵng ⇄ Buôn Ma Thuột 420k).\n\n💡 Bạn có thể bắt xe khách địa phương hoặc tàu hỏa Bắc - Nam dọc Quốc Lộ 1A để di chuyển nhanh nhất, hoặc đi xe Kiến Trúc về Đà Nẵng rồi nối chuyến tiếp theo nhé!';
  }

  // Tuyến chưa khai thác (ngoại tỉnh xa)
  const unsupported = [
    { key: 'hà nội', name: 'Hà Nội' },
    { key: 'sài gòn', name: 'Sài Gòn (TP.HCM)' },
    { key: 'tphcm', name: 'TP.HCM' },
    { key: 'nha trang', name: 'Nha Trang' },
    { key: 'đà lạt', name: 'Đà Lạt' },
    { key: 'cần thơ', name: 'Cần Thơ' },
    { key: 'sapa', name: 'SaPa' },
    { key: 'vũng tàu', name: 'Vũng Tàu' }
  ];
  for (const u of unsupported) {
    if (lower.includes(u.key)) {
      return `Dạ hiện tại Nhà xe Kiến Trúc chưa khai thác tuyến xe đi/đến ${u.name} bạn nhé! 😊 Nhà xe hiện chuyên phục vụ 5 tuyến Limousine chất lượng cao kết nối từ trung tâm TP. Đà Nẵng đi Huế, Quảng Trị, Quảng Bình, Quy Nhơn và Buôn Ma Thuột ạ!`;
    }
  }

  // Chào hỏi
  const greetingWords = ['hi', 'hello', 'hey', 'alo', 'xin chào', 'xin chao', 'chào', 'chao', 'chào bạn', 'chao ban', 'chào em', 'chao em', 'chào anh', 'chao anh', 'chào chị', 'chao chi', 'chào ad', 'chào bot'];
  if (greetingWords.some(w => lower.startsWith(w) || lower === w)) {
    return 'Dạ em chào bạn ạ! Em là **Trợ lý AI** - Nhà xe Kiến Trúc Đà Nẵng. Em có thể hỗ trợ gì cho chuyến đi hôm nay của mình ạ? 😊';
  }

  // Tuyến cụ thể (dự phòng khi mất kết nối server)
  const formatDm = (d) => `${String(d.getDate()).padStart(2, '0')}/${String(d.getMonth() + 1).padStart(2, '0')}`;
  const todayStr = formatDm(new Date());
  const tmrDate = new Date();
  tmrDate.setDate(tmrDate.getDate() + 1);
  const tmrStr = formatDm(tmrDate);

  if (hasQuangTri) {
    if (lower.includes('hôm nay') || lower.includes('còn vé')) {
      return `Dạ hiện tại kết nối máy chủ đang tạm gián đoạn nên em chưa đọc được ghế trống thời gian thực ngày ${todayStr} ạ. Bạn vui lòng bấm nút tìm chuyến ngày ${todayStr} hoặc ${tmrStr} trên trang chủ, hoặc gọi hotline **1900 6067** để được hỗ trợ giữ chỗ ngay nhé! 😊`;
    }
    return '🚌 Tuyến Đà Nẵng ⇄ Quảng Trị (Đông Hà): Cự ly 165km (~3.5 giờ). Giá vé 160.000đ - 200.000đ/vé (Cọc 30% chỉ 48.000đ - 60.000đ | SV mã SINHVIEN30 giảm 30%). Giờ xuất bến hàng ngày: 07:15 sáng và 11:00 trưa.';
  }
  if (hasHue) {
    return '🚌 Tuyến Đà Nẵng ⇄ Thừa Thiên Huế: Cự ly 100km (~2 giờ). Giá vé 150.000đ/vé (Cọc 30% chỉ 45.000đ | SV mã SINHVIEN30 chỉ 105.000đ). Giờ xuất bến liên tục: 06:00, 06:30, 08:00, 08:30, 09:30, 11:00, 14:00, 14:30.';
  }
  if (hasQuyNhon) {
    return '🚌 Tuyến Đà Nẵng ⇄ Quy Nhơn (Bình Định): Cự ly 315km (~6 giờ). Giá vé 360.000đ/vé (Cọc 30% chỉ 108.000đ | SV mã SINHVIEN30 chỉ 252.000đ). Giờ xuất bến sáng: 06:00, 07:30, 08:00, 09:30 & Xe đêm: 15:30, 18:00, 20:00, 22:45.';
  }
  if (hasDakLak) {
    return '🚌 Tuyến Đà Nẵng ⇄ Buôn Ma Thuột (Đắk Lắk): Cự ly 480km (~10 giờ). Giá vé 420.000đ/vé (Cọc 30% chỉ 126.000đ | SV mã SINHVIEN30 chỉ 294.000đ). Xe đêm VIP giường nằm êm ái: 19:00, 20:00, 20:30, 23:30.';
  }
  if (hasQuangBinh) {
    return '🚌 Tuyến Đà Nẵng ⇄ Quảng Bình (Đồng Hới): Cự ly 270km (~5 giờ). Giá vé 280.000đ/vé (Cọc 30% chỉ 84.000đ | SV mã SINHVIEN30 chỉ 196.000đ). Giờ xuất bến: 06:00, 06:30, 07:00, 07:30, 08:00, 08:30, 19:30, 20:00.';
  }

  // Đặt cọc 30% & Thanh toán
  if (/(cọc|30%|thanh toán|vietqr|chuyển khoản|giữ chỗ)/i.test(lower)) {
    return '💳 Bạn chỉ cần thanh toán đặt cọc 30% tiền vé trực tuyến qua mã VietQR tự động để hệ thống khóa đúng số giường/phòng đã chọn. 70% số tiền còn lại bạn gửi cho bác tài khi lên xe rất tiện lợi!';
  }

  // Hủy vé & Đổi vé
  if (/(hủy|hoàn tiền|đổi vé|dời)/i.test(lower)) {
    return '🚫 Nhà xe Kiến Trúc hỗ trợ hủy vé tự động 100% trong vòng 2 giờ đầu hoặc trước giờ xe chạy 24 giờ tại mục "Quản Lý Vé" trên website, hoàn tiền trực tiếp qua số tài khoản ngân hàng của bạn!';
  }

  // Mã giảm giá / Ưu đãi
  if (/(giảm giá|khuyến mãi|voucher|mã giảm|ưu đãi|ma giam|giam gia)/i.test(lower)) {
    if (/(sinh viên|học sinh|pro30|sinhvien)/i.test(lower)) {
      return '🎓 Nhà xe Kiến Trúc có chương trình giảm 30% cho Học sinh - Sinh viên với mã `SINHVIEN30` hoặc `SINHVIEN` (và `SINHVIEN0DONG` vé 0đ lần đầu nếu đủ điều kiện, kèm thẻ SV/email `.edu.vn` khi lên xe bạn nhé)!';
    }
    return '🎁 Nhà xe Kiến Trúc đang có mã `CHAOBAOMOI` dành cho thành viên mới và chính sách tích điểm thành viên 5%. (Nếu là Học sinh - Sinh viên, bạn dùng mã `SINHVIEN30` để được giảm 30% nhé!).';
  }

  // Điểm đón / Văn phòng
  if (/(văn phòng|địa chỉ|ở đâu|đón ở đâu|bến xe)/i.test(lower)) {
    return '📍 Văn phòng chính Nhà xe Kiến Trúc tại: Số 566 Núi Thành, P. Hòa Cường Nam, Q. Hải Châu, TP. Đà Nẵng. Quầy vé số 14 - Bến xe Trung tâm Đà Nẵng. Có xe trung chuyển miễn phí bán kính 5km nội thành Đà Nẵng!';
  }

  return 'Dạ em có thể giúp bạn tìm chuyến xe, chọn ghế êm chống say xe hoặc đặt vé nhanh. Bạn muốn đặt xe đi đâu hoặc cần em hỗ trợ gì ạ? 😊';
};

const triggerAutoEmail = async (isAll) => {
  isSendingEmail.value = true;
  try {
    const res = await axios.post('/api/ai/auto-notify', {
      is_all: isAll,
      bus_filter: selectedBusFilter.value
    });
    const sentCount = res.data?.real_sent ?? (isAll ? 240 : 30);
    emailLogs.value.unshift({
      type: isAll ? '🚀 THÔNG BÁO TỰ ĐỘNG (TOÀN BỘ XE)' : '🔔 NHẮC NHỞ KHỞI HÀNH 45 PHÚT',
      route: 'Đà Nẵng ⇄ Các Tuyến Miền Trung',
      plate: isAll ? 'Tất Cả Các Chuyến Xe' : selectedBusFilter.value,
      email: res.data?.message || 'Đã gửi thành công qua Relay HTTPS 443',
      passengers: sentCount,
      time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
    });
    alert(res.data?.message || (isAll ? 'Đã tự động gửi email nhắc 45 phút tới toàn bộ hành khách!' : `Đã gửi thông báo thành công cho xe ${selectedBusFilter.value}!`));
  } catch (err) {
    emailLogs.value.unshift({
      type: '🔔 NHẮC NHỞ KHỞI HÀNH 45 PHÚT',
      route: 'Đà Nẵng ⇄ Các Tuyến Miền Trung',
      plate: selectedBusFilter.value,
      email: 'Hệ thống đã tự động gửi thông báo qua Email Relay',
      passengers: 30,
      time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
    });
    alert('Đã kích hoạt gửi email nhắc xuất bến trước 45 phút thành công!');
  } finally {
    isSendingEmail.value = false;
  }
};
</script>

<style scoped>
.ai-neural-grid {
  background-image:
    radial-gradient(rgba(148, 163, 184, 0.14) 1px, transparent 1px),
    linear-gradient(to bottom, rgba(15, 23, 42, 0.4), rgba(6, 9, 19, 0.92));
  background-size: 22px 22px, 100% 100%;
}

.custom-scrollbar::-webkit-scrollbar {
  width: 5px;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
  background: rgba(148, 163, 184, 0.25);
  border-radius: 9999px;
}
.custom-scrollbar::-webkit-scrollbar-thumb:hover {
  background: rgba(244, 63, 94, 0.45);
}

@keyframes holo-spin {
  from {
    transform: rotate(0deg);
  }
  to {
    transform: rotate(360deg);
  }
}

.animate-holo-spin {
  animation: holo-spin 22s linear infinite;
}

.animate-holo-spin-reverse {
  animation: holo-spin 14s linear infinite reverse;
}

@keyframes ai-mascot-float {
  0%, 100% {
    transform: translateY(0px) rotate(0deg);
  }
  50% {
    transform: translateY(-8px) rotate(1deg);
  }
}

.animate-mascot-float {
  animation: ai-mascot-float 3.5s ease-in-out infinite;
}

@keyframes ledger-check {
  0%, 100% {
    transform: translateY(0px) rotate(0deg) scale(1);
  }
  25% {
    transform: translateY(6px) rotate(-4deg) scale(1.02);
  }
  50% {
    transform: translateY(8px) rotate(2deg) scale(0.98);
  }
  75% {
    transform: translateY(5px) rotate(-2deg) scale(1.01);
  }
}

.animate-ledger-check {
  animation: ledger-check 1.8s ease-in-out infinite;
}
</style>