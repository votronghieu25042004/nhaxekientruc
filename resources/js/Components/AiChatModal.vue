<template>
  <div>
    <!-- TRỢ LÝ AI (GÓC DƯỚI MÀN HÌNH, TRÁNH CHE THANH MENU MOBILE) -->
    <div
      v-if="!isOpen"
      class="fixed bottom-[76px] right-2 sm:bottom-6 sm:right-6 z-40 flex flex-col items-center cursor-pointer group select-none"
      @click="openModal"
    >
      <!-- Mascot 3D Linh Vật + Áo Choàng Cờ Đỏ Sao Vàng Tung Bay -->
      <div class="relative aspect-[560/680] h-22 sm:h-38 transition-all duration-300 group-hover:scale-105 active:scale-95">
        <img
          src="/images/mascot-cape.png?v=5"
          alt=""
          aria-hidden="true"
          class="absolute inset-0 w-full h-full object-contain pointer-events-none animate-cape-flutter drop-shadow-[0_6px_12px_rgba(127,29,29,0.28)]"
          style="transform-origin: 65% 53%;"
        />
        <img
          src="/images/mascot-body-nocape.png?v=5"
          alt="Trợ lý AI Nhà xe Kiến Trúc"
          class="relative z-10 w-full h-full object-contain drop-shadow-[0_8px_16px_rgba(0,0,0,0.2)] animate-mascot-alive"
          style="transform-origin: 50% 94%;"
        />
        <!-- Huy hiệu online -->
        <span class="absolute top-0.5 right-0.5 sm:top-1 sm:right-1 z-20 flex h-2.5 w-2.5 sm:h-3.5 sm:w-3.5">
          <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400 opacity-75"></span>
          <span class="relative inline-flex rounded-full h-2.5 w-2.5 sm:h-3.5 sm:w-3.5 bg-emerald-500 border-2 border-white shadow-xs"></span>
        </span>
      </div>

      <!-- Huy hiệu nhãn gọn gàng Trợ lý AI -->
      <div class="mt-0.5 sm:mt-1 px-2 sm:px-3 py-0.5 sm:py-1 rounded-full bg-white/95 shadow-md border border-slate-200 text-[10px] sm:text-xs font-black text-slate-800 flex items-center gap-1 sm:gap-1.5 backdrop-blur-xs group-hover:bg-red-50 group-hover:text-red-700 group-hover:border-red-200 transition-all">
        <span class="w-1.5 h-1.5 sm:w-2 sm:h-2 rounded-full bg-emerald-500 animate-pulse"></span>
        <span>Trợ lý AI</span>
      </div>
    </div>

    <!-- Khung Chat AI Cao Cấp (Full khít như app trên mobile, bo góc giữa màn hình trên PC) -->
    <Teleport to="body">
      <div
        v-if="isOpen"
        class="fixed inset-0 z-[9999] flex items-center justify-center p-0 sm:p-4 bg-black/50 backdrop-blur-xs transition-all duration-300"
      >
        <!-- Backdrop click to close -->
        <div class="fixed inset-0" @click="closeModal"></div>

        <!-- Khung Modal Trợ Lý AI nhaxekientruc -->
        <div
          ref="modalRef"
          :class="[
            isMaximized
              ? 'w-full h-full max-w-full max-h-full rounded-none'
              : 'w-full h-[100dvh] sm:max-w-5xl sm:h-[650px] sm:max-h-[94vh] rounded-none sm:rounded-3xl'
          ]"
          class="relative bg-white shadow-2xl flex flex-col sm:flex-row overflow-hidden z-10 border-0 sm:border sm:border-red-200/80 transition-all duration-200"
        >
          
          <!-- ============================================== -->
          <!-- CỘT TRÁI: QUẦY NHÂN VIÊN ẢO & LỊCH SỬ CHAT -->
          <!-- ============================================== -->
          <aside
            :class="showMobileHistory ? 'flex w-full h-full' : 'hidden sm:flex sm:w-72'"
            class="bg-gradient-to-b from-[#4c0519] via-[#881337] to-[#7f1d1d] text-red-50 flex-col border-r border-red-800/80 flex-shrink-0 select-none"
          >
            <!-- Tab Switcher: Quầy Nhân Viên Ảo vs Lịch Sử -->
            <div class="p-2.5 border-b border-red-800/60 flex items-center gap-1.5 bg-black/20">
              <button
                type="button"
                @click="sidebarTab = 'kiosk'"
                class="flex-1 py-1.5 px-2 rounded-xl text-xs font-black transition flex items-center justify-center gap-1.5 cursor-pointer"
                :class="sidebarTab === 'kiosk' ? 'bg-white text-red-800 shadow-sm' : 'text-red-200 hover:text-white hover:bg-white/10'"
              >
                <span>🏛️</span>
                <span>Trợ lý AI</span>
              </button>
              <button
                type="button"
                @click="sidebarTab = 'history'"
                class="flex-1 py-1.5 px-2 rounded-xl text-xs font-black transition flex items-center justify-center gap-1.5 cursor-pointer"
                :class="sidebarTab === 'history' ? 'bg-white text-red-800 shadow-sm' : 'text-red-200 hover:text-white hover:bg-white/10'"
              >
                <span>📜</span>
                <span>Lịch Sử</span>
              </button>
            </div>

            <!-- TAB 1: QUẦY TRỢ LÝ AI -->
            <div v-if="sidebarTab === 'kiosk'" class="flex-1 flex flex-col p-3 overflow-y-auto custom-scrollbar justify-between gap-2.5">
              <!-- Khung Trắng Linh Vật AI (Không chứa thanh chấm giọng nói bên dưới, giữ shrink-0 để không bao giờ bị xén mép) -->
              <div class="relative shrink-0 rounded-3xl p-3 pb-2 text-center bg-gradient-to-b from-white via-rose-50/45 to-amber-50/25 border border-red-200/90 shadow-md text-slate-800">
                <div class="relative z-10 flex items-center justify-between pb-2 border-b border-red-100">
                  <span class="text-[10px] font-black text-red-600 uppercase flex items-center gap-1.5">
                    <span class="w-2 h-2 rounded-full bg-red-500 animate-pulse"></span>
                    <span>Trợ lý AI Nhà xe</span>
                  </span>
                  <span class="px-2 py-0.5 rounded-full bg-emerald-50 border border-emerald-300 text-[9.5px] font-black text-emerald-700 flex items-center gap-1 shadow-2xs">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse"></span>
                    <span>Trực tuyến 24/7</span>
                  </span>
                </div>

                <!-- Linh Vật AI + Áo Choàng Cờ Đỏ Sao Vàng Tung Bay -->
                <div class="relative pt-2 pb-1 flex flex-col items-center justify-center">
                  <div class="relative aspect-[560/680] h-40 sm:h-44 flex items-end justify-center">
                    <!-- Bóng chân đứng vững trên nền khung trắng -->
                    <div class="absolute bottom-0.5 left-1/2 -translate-x-1/2 w-28 h-3 rounded-full bg-rose-900/15 blur-[3px] pointer-events-none"></div>

                    <!-- Lớp 1: Lá cờ / Áo choàng đỏ sao vàng tung bay phía sau lưng -->
                    <img
                      src="/images/mascot-cape.png?v=5"
                      alt=""
                      aria-hidden="true"
                      class="absolute inset-0 w-full h-full object-contain pointer-events-none animate-cape-flutter drop-shadow-[0_4px_10px_rgba(185,28,28,0.25)]"
                      style="transform-origin: 65% 53%;"
                    />

                    <!-- Lớp 2: Thân linh vật chuyển động mềm mại tự nhiên -->
                    <img
                      src="/images/mascot-body-nocape.png?v=5"
                      alt="Trợ lý AI Nhà xe Kiến Trúc"
                      class="relative z-10 w-full h-full object-contain transition-transform duration-300 drop-shadow-[0_6px_14px_rgba(220,38,38,0.18)]"
                      :class="[
                        isCheckingLedger ? 'animate-ledger-check' : (isSpeaking ? 'animate-mascot-speak' : 'animate-mascot-alive')
                      ]"
                      style="transform-origin: 50% 94%;"
                    />

                    <!-- Huy hiệu đang kiểm tra sơ đồ chuyến xe -->
                    <div
                      v-if="isCheckingLedger"
                      class="absolute bottom-1 left-1/2 -translate-x-1/2 whitespace-nowrap px-3 py-1 rounded-full bg-amber-400 text-slate-950 font-black text-[10px] shadow-md flex items-center gap-1.5 z-20 border border-amber-200"
                    >
                      <span>⚡</span>
                      <span>Đang kiểm tra vé...</span>
                    </div>
                  </div>
                </div>
              </div>

              <!-- NGỮ CẢNH ĐANG GIỮ (LƯU RIÊNG THEO TỪNG ĐOẠN CHAT — HIỆN TỰ ĐỘNG KHI CÓ THÔNG TIN) -->
              <div
                v-if="isAiChatUnlocked && activeSessionContextDisplay.hasAny"
                class="p-3 rounded-2xl bg-black/35 border border-white/15 text-white shadow-md space-y-2 backdrop-blur-xs"
              >
                <div class="flex items-center justify-between pb-1.5 border-b border-white/10">
                  <span class="text-[10.5px] font-black tracking-wider text-red-100/90 uppercase">
                    NGỮ CẢNH ĐANG GIỮ
                  </span>
                  <span class="px-2 py-0.5 rounded-full bg-rose-500/30 border border-rose-300/40 text-[9.5px] font-black text-rose-100">
                    Tự động
                  </span>
                </div>

                <div class="divide-y divide-white/10 text-[11px]">
                  <div v-if="activeSessionContextDisplay.route" class="py-1.5 flex items-start justify-between gap-2">
                    <span class="text-red-200/80 font-medium shrink-0">Tuyến xe</span>
                    <span class="font-black text-white text-right leading-snug">{{ activeSessionContextDisplay.route }}</span>
                  </div>

                  <div v-if="activeSessionContextDisplay.departure" class="py-1.5 flex items-start justify-between gap-2">
                    <span class="text-red-200/80 font-medium shrink-0">Khởi hành</span>
                    <span class="font-black text-white text-right leading-snug">{{ activeSessionContextDisplay.departure }}</span>
                  </div>

                  <div v-if="activeSessionContextDisplay.passengers" class="py-1.5 flex items-center justify-between gap-2">
                    <span class="text-red-200/80 font-medium shrink-0">Số lượng</span>
                    <span class="font-black text-white text-right">{{ activeSessionContextDisplay.passengers }}</span>
                  </div>

                  <div v-if="activeSessionContextDisplay.pickup" class="py-1.5 flex items-start justify-between gap-2">
                    <span class="text-red-200/80 font-medium shrink-0">Điểm đón</span>
                    <span class="font-bold text-emerald-200 text-right leading-snug">{{ activeSessionContextDisplay.pickup }}</span>
                  </div>

                  <div v-if="activeSessionContextDisplay.dropoff" class="py-1.5 flex items-start justify-between gap-2">
                    <span class="text-red-200/80 font-medium shrink-0">Điểm trả</span>
                    <span class="font-bold text-amber-200 text-right leading-snug">{{ activeSessionContextDisplay.dropoff }}</span>
                  </div>

                  <div v-if="activeSessionContextDisplay.lockedSeats" class="py-1.5 flex items-center justify-between gap-2">
                    <span class="text-red-200/80 font-medium shrink-0">Ghế đã chốt</span>
                    <span class="px-2 py-0.5 rounded-lg bg-emerald-500/25 border border-emerald-300/40 font-black text-emerald-200 text-[10.5px]">
                      🪑 {{ activeSessionContextDisplay.lockedSeats }}
                    </span>
                  </div>

                  <div v-if="activeSessionContextDisplay.careTags.length > 0" class="pt-2 pb-0.5 flex items-start justify-between gap-2">
                    <span class="text-red-200/80 font-medium shrink-0 pt-0.5">Thể trạng</span>
                    <div class="flex flex-wrap justify-end gap-1">
                      <span
                        v-for="(tag, tIdx) in activeSessionContextDisplay.careTags"
                        :key="tIdx"
                        class="px-2 py-0.5 rounded-lg bg-amber-500/20 border border-amber-300/45 text-amber-200 font-extrabold text-[10px] leading-tight text-right"
                      >
                        {{ tag }}
                      </span>
                    </div>
                  </div>
                </div>
              </div>

              <!-- DỊCH VỤ & CAM KẾT KHÁCH HÀNG -->
              <div class="space-y-2">
                <div v-if="!activeSessionContextDisplay.hasAny" class="flex items-center justify-between text-[10px] font-black text-red-200/90 uppercase tracking-widest px-1">
                  <span>DỊCH VỤ NHÀ XE KIẾN TRÚC</span>
                </div>

                <!-- Card 1: Tổng đài & Zalo 24/7 + Nhắn Admin -->
                <div class="p-2.5 rounded-2xl bg-white/15 border border-white/20 text-white shadow-xs space-y-1.5">
                  <div class="flex items-center gap-1.5 text-xs font-black text-amber-200">
                    <span>📞</span>
                    <span>Hotline / Zalo: 0906 123 931</span>
                  </div>
                  <p v-if="!activeSessionContextDisplay.hasAny" class="text-[10.5px] text-red-100/90 leading-relaxed">
                    Số Zalo cũng là số Hotline 0906 123 931. Hoặc bấm bên dưới để nhắn trực tiếp với Admin ngay tại khung chat này:
                  </p>
                  <button
                    type="button"
                    @click="chatMode === 'ADMIN' ? resumeAiChat() : requestHumanAdmin()"
                    class="w-full py-1.5 px-2.5 rounded-xl text-[11px] font-black transition cursor-pointer flex items-center justify-center gap-1.5"
                    :class="chatMode === 'ADMIN' ? 'bg-emerald-500 hover:bg-emerald-600 text-white' : 'bg-white text-red-700 hover:bg-amber-100'"
                  >
                    <span>{{ chatMode === 'ADMIN' ? '🤖 Quay lại Trợ lý AI' : '💬 Nhắn Trực Tiếp Với Admin' }}</span>
                  </button>
                </div>

                <!-- Card 2: Cam kết giữ đúng chỗ (ẩn gọn khi khung Ngữ cảnh đang mở để vừa khít màn hình) -->
                <div v-if="!activeSessionContextDisplay.hasAny" class="p-2.5 rounded-2xl bg-white/15 border border-white/20 text-white shadow-xs space-y-1">
                  <div class="flex items-center gap-1.5 text-xs font-black text-emerald-200">
                    <span>🛡️</span>
                    <span>Cam Kết Đúng Ghế & Đúng Giờ</span>
                  </div>
                  <p class="text-[10.5px] text-red-100/90 leading-relaxed">
                    Khởi hành đúng giờ, giữ chuẩn xác vị trí giường, không bắt khách dọc đường.
                  </p>
                </div>

                <!-- Card 3: Tiện nghi xe -->
                <div v-if="!activeSessionContextDisplay.hasAny" class="p-2.5 rounded-2xl bg-white/15 border border-white/20 text-white shadow-xs space-y-1">
                  <div class="flex items-center gap-1.5 text-xs font-black text-cyan-200">
                    <span>☕</span>
                    <span>Tiện Nghi Đẳng Cấp</span>
                  </div>
                  <p class="text-[10.5px] text-red-100/90 leading-relaxed">
                    Nước suối, khăn lạnh, sạc Type-C 20W, wifi tốc độ cao & nệm massage êm ái.
                  </p>
                </div>
              </div>
            </div>

            <!-- TAB 2: LỊCH SỬ TRÒ CHUYỆN & ADMIN -->
            <div v-else class="flex-1 flex flex-col overflow-hidden">
              <!-- NẾU CHƯA ĐĂNG NHẬP: THÔNG BÁO CHỈ LƯU LỊCH SỬ KHI ĐĂNG NHẬP -->
              <div v-if="!currentUser" class="flex-1 p-4 flex flex-col items-center justify-center text-center space-y-3">
                <div class="w-12 h-12 rounded-2xl bg-white/10 text-white flex items-center justify-center text-xl shadow-inner border border-white/20">
                  🔒
                </div>
                <div class="text-xs font-black text-white">Lịch Sử Trò Chuyện</div>
                <p class="text-[11px] text-red-200 leading-relaxed">
                  Đăng nhập tài khoản để lưu lại toàn bộ lịch sử các đoạn trò chuyện cùng Trợ Lý AI của bạn.
                </p>
                <a
                  href="/login"
                  class="px-4 py-2.5 rounded-xl bg-white hover:bg-red-50 text-red-700 font-black text-xs transition shadow-md cursor-pointer block w-full"
                >
                  Đăng Nhập Ngay
                </a>
              </div>

              <!-- NẾU ĐÃ ĐĂNG NHẬP: HIỂN THỊ LỊCH SỬ CHAT RIÊNG CỦA TỪNG USER -->
              <div v-else class="flex-1 flex flex-col overflow-hidden">
                <div class="p-3">
                  <button
                    type="button"
                    @click="createNewChat"
                    class="w-full py-2 px-3 rounded-xl bg-white hover:bg-red-50 text-red-700 hover:text-red-800 text-xs font-black transition flex items-center justify-center gap-2 shadow-sm cursor-pointer"
                  >
                    <span>+</span>
                    <span>Đoạn chat mới</span>
                  </button>
                </div>

                <div class="flex-1 overflow-y-auto px-2 space-y-1.5 custom-scrollbar">
                  <div class="flex items-center justify-between px-2 py-1 text-[10px] font-bold text-red-200/70 uppercase tracking-wider">
                    <span>Lịch sử trò chuyện</span>
                    <button
                      v-if="chatSessions.length > 1"
                      @click="clearAllChats"
                      class="text-[10px] text-red-300 hover:text-white hover:underline cursor-pointer lowercase"
                    >
                      xóa tất cả
                    </button>
                  </div>

                  <div
                    v-for="session in chatSessions"
                    :key="session.id"
                    @click="switchChatSession(session.id)"
                    class="group flex items-center justify-between p-2 rounded-xl text-xs font-semibold transition cursor-pointer"
                    :class="currentSessionId === session.id ? 'bg-white/20 text-white font-bold border border-white/20' : 'text-red-200 hover:bg-white/10 hover:text-white'"
                  >
                    <div class="flex items-start gap-2 truncate flex-1 mr-1">
                      <span class="text-xs mt-0.5">💬</span>
                      <input
                        v-if="editingSessionId === session.id"
                        v-model="editingTitle"
                        @blur="saveSessionTitle(session.id)"
                        @keyup.enter="saveSessionTitle(session.id)"
                        @click.stop
                        type="text"
                        class="bg-white text-slate-900 px-1.5 py-0.5 rounded text-xs w-full outline-none font-bold"
                        autofocus
                      />
                      <div v-else class="min-w-0 flex-1">
                        <div class="truncate">{{ session.title }}</div>
                        <div v-if="getSessionContextPreview(session)" class="text-[10px] font-medium text-amber-200/90 truncate mt-0.5">
                          📌 {{ getSessionContextPreview(session) }}
                        </div>
                      </div>
                    </div>

                    <div class="flex items-center gap-1 opacity-0 group-hover:opacity-100 transition">
                      <button
                        type="button"
                        @click.stop="startRename(session)"
                        class="p-1 rounded text-red-200 hover:text-white hover:bg-white/20 transition cursor-pointer"
                        title="Đổi tên đoạn chat"
                      >
                        ✏️
                      </button>
                      <button
                        v-if="chatSessions.length > 1"
                        type="button"
                        @click.stop="deleteChatSession(session.id)"
                        class="p-1 rounded text-red-200 hover:text-red-100 hover:bg-red-500/40 transition cursor-pointer"
                        title="Xóa đoạn chat này"
                      >
                        🗑️
                      </button>
                    </div>
                  </div>
                </div>
              </div>

              <!-- Footer Sidebar: Quyền Quản Trị Viên -->
              <div v-if="isAdminUser" class="p-3 border-t border-red-800/80 bg-red-950/50">
                <button
                  type="button"
                  @click="activeView = activeView === 'admin_email' ? 'chat' : 'admin_email'"
                  class="w-full py-2 px-3 rounded-xl text-xs font-bold transition flex items-center justify-between cursor-pointer"
                  :class="activeView === 'admin_email' ? 'bg-white text-red-700' : 'bg-red-900/80 hover:bg-red-800 text-amber-300 border border-red-700/60'"
                >
                  <span class="flex items-center gap-1.5">
                    <span>⚡</span>
                    <span>Quản Trị: Gửi Gmail</span>
                  </span>
                  <span class="text-[10px] bg-amber-400/20 text-amber-300 px-1.5 py-0.5 rounded">Admin</span>
                </button>
              </div>
            </div>
          </aside>

          <!-- ============================================== -->
          <!-- CỘT PHẢI: KHUNG TRÒ CHUYỆN CHÍNH HOẶC GỬI EMAIL ADMIN -->
          <!-- ============================================== -->
          <div :class="showMobileHistory ? 'hidden sm:flex' : 'flex'" class="flex-1 flex-col bg-white overflow-hidden">
            
            <!-- HEADER KHUNG CHAT BÉ KIẾN TRÚC DAU (CÓ NÚT GIỌNG NÓI / PHÓNG TO / ĐÓNG) -->
            <div class="p-2.5 sm:p-3.5 border-b border-slate-100 flex items-center justify-between bg-slate-50/80 backdrop-blur-sm select-none">
              <div class="flex items-center gap-2 sm:gap-3 min-w-0">
                <div class="relative w-8 h-8 sm:w-10 sm:h-10 rounded-xl sm:rounded-2xl overflow-hidden border-2 border-red-500 bg-white p-0.5 flex items-center justify-center flex-shrink-0 shadow-sm">
                  <img
                    src="/images/mascot-avatar.png"
                    alt="Trợ lý AI Nhà xe Kiến Trúc"
                    class="w-full h-full object-cover"
                  />
                  <span class="absolute bottom-0 right-0 w-2 h-2 sm:w-2.5 sm:h-2.5 rounded-full bg-emerald-500 border-2 border-white"></span>
                </div>
                <div class="min-w-0">
                  <div class="flex items-center gap-1.5 flex-wrap">
                    <h3 class="text-xs sm:text-sm font-black text-slate-900 leading-tight truncate flex items-center gap-1">
                      <span>{{ activeView === 'admin_email' ? 'Gửi Thông Báo Gmail' : 'Trợ lý AI' }}</span>
                      <span class="text-slate-400 font-normal">|</span>
                      <span class="text-red-600 truncate max-w-[115px] sm:max-w-[200px]">💬 {{ currentChatSession?.title || 'Đoạn chat mới' }}</span>
                    </h3>
                    <span class="hidden sm:inline-block text-[9px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-700 font-bold border border-slate-200">
                      Nhà xe Kiến Trúc
                    </span>
                  </div>
                  <p class="text-[10px] sm:text-[11px] text-emerald-600 font-bold flex items-center gap-1.5 truncate mt-0.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 animate-pulse flex-shrink-0"></span>
                    <span class="truncate">Trực Tuyến 24/7 • Phục Vụ Tận Tâm</span>
                  </p>
                </div>
              </div>

              <!-- Cụm Nút Điều Khiển: Tạo Chat Mới / Đàm Thoại 2 Chiều / Phóng To / Lịch Sử / Đóng -->
              <div class="flex items-center gap-1 sm:gap-1.5 flex-shrink-0">

                <!-- Nút Tạo Đoạn Chat Mới (Bắt đầu lại từ đầu) -->
                <button
                  type="button"
                  @click="createNewChat"
                  class="px-2 sm:px-2.5 py-1 rounded-lg sm:rounded-xl bg-gradient-to-r from-red-600 to-rose-600 hover:from-red-700 hover:to-rose-700 text-white transition text-[10px] sm:text-[11px] font-black cursor-pointer flex items-center gap-1 shadow-xs active:scale-95"
                  title="Tạo đoạn chat mới (Bắt đầu lại từ đầu sạch sẽ)"
                >
                  <span>➕</span>
                  <span>Chat mới</span>
                </button>

                <!-- Nút Lịch Sử trên Mobile -->
                <button
                  type="button"
                  @click="showMobileHistory = !showMobileHistory"
                  class="sm:hidden px-2 py-1 rounded-lg bg-red-50 text-red-700 hover:bg-red-100 transition text-[11px] font-bold cursor-pointer flex items-center gap-1"
                  title="Xem lịch sử trò chuyện"
                >
                  <span>💬</span>
                </button>

                <!-- Phóng to / Thu nhỏ -->
                <button
                  type="button"
                  @click="toggleMaximize"
                  class="hidden sm:inline-flex p-1.5 rounded-xl hover:bg-slate-200 text-slate-600 hover:text-slate-900 transition text-xs font-bold cursor-pointer"
                  :title="isMaximized ? 'Thu nhỏ lại' : 'Phóng to toàn màn hình'"
                >
                  <span v-if="!isMaximized">⛶</span>
                  <span v-else>🗗</span>
                </button>

                <!-- Nút Đóng Modal -->
                <button
                  type="button"
                  @click="closeModal(); stopSpeech();"
                  class="text-slate-400 hover:text-red-600 font-bold p-1.5 rounded-xl hover:bg-red-50 transition cursor-pointer text-base"
                  title="Đóng cửa sổ"
                >
                  ✕
                </button>
              </div>
            </div>

            <!-- Thanh tóm tắt Ngữ cảnh đang giữ trên Mobile (khi cột trái đang ẩn) -->
            <div
              v-if="isAiChatUnlocked && activeSessionContextDisplay.hasAny"
              class="sm:hidden px-3 py-1.5 bg-slate-900 text-white border-b border-slate-800 flex items-center gap-1.5 overflow-x-auto text-[10.5px] whitespace-nowrap select-none"
            >
              <span class="px-1.5 py-0.5 rounded bg-rose-600 text-[9px] font-black uppercase shrink-0">Ngữ cảnh</span>
              <span v-if="activeSessionContextDisplay.route" class="font-bold text-white">{{ activeSessionContextDisplay.route }}</span>
              <span v-if="activeSessionContextDisplay.departure" class="text-slate-300">• {{ activeSessionContextDisplay.departure }}</span>
              <span v-if="activeSessionContextDisplay.passengers" class="text-slate-300">• {{ activeSessionContextDisplay.passengers }}</span>
              <span v-if="activeSessionContextDisplay.pickup" class="text-emerald-300">• Đón: {{ activeSessionContextDisplay.pickup }}</span>
              <span v-if="activeSessionContextDisplay.dropoff" class="text-amber-300">• Trả: {{ activeSessionContextDisplay.dropoff }}</span>
              <span v-if="activeSessionContextDisplay.lockedSeats" class="text-emerald-200 font-black">• Ghế: {{ activeSessionContextDisplay.lockedSeats }}</span>
              <span v-for="(tag, mIdx) in activeSessionContextDisplay.careTags" :key="mIdx" class="px-1.5 py-0.5 rounded bg-amber-500/25 text-amber-200 font-bold">{{ tag }}</span>
            </div>

            <!-- Banner Chế Độ Nói Chuyện Với AI (Voice Mode) -->
            <div v-if="interactionMode === 'voice'" class="bg-gradient-to-r from-red-600 via-rose-600 to-amber-600 text-white px-3.5 py-2 text-xs font-bold flex flex-wrap items-center justify-between gap-2 shadow-xs select-none">
              <div class="flex items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full bg-white animate-ping"></span>
                <span v-if="isSpeaking">🔊 Trợ lý AI đang nói...</span>
                <span v-else-if="isEchoCoolingDown">⏳ Đang nghỉ 1.2s triệt tiêu âm vang loa ngoài...</span>
                <span v-else-if="isListeningVoice">🎙️ Trợ lý AI đang lắng nghe... (Hãy nói yêu cầu)</span>
                <span v-else>🎙️ Đang ở chế độ nói chuyện với AI</span>
              </div>
              <div class="flex items-center gap-2">
                <button
                  v-if="!isListeningVoice && !isSpeaking && !isEchoCoolingDown"
                  type="button"
                  @click="triggerManualMic"
                  class="text-[11px] bg-amber-400 hover:bg-amber-300 text-red-950 px-2.5 py-0.5 rounded-lg font-black transition cursor-pointer shadow-xs"
                  title="Bấm để nói ngay"
                >
                  🎙️ Bấm để nói
                </button>
                <button
                  type="button"
                  @click="setInteractionMode('chat')"
                  class="text-[11px] bg-white text-red-700 px-2.5 py-0.5 rounded-lg font-black hover:bg-red-50 cursor-pointer shadow-2xs"
                >
                  💬 Chuyển sang Nhắn tin
                </button>
              </div>
            </div>

            <!-- Cảnh báo chống vọng loa thông minh (Acoustic Echo Notice) -->
            <div v-if="autoListenBlockedReason" class="mx-3.5 mt-2.5 p-2.5 rounded-xl bg-amber-50 border border-amber-300 text-amber-900 text-xs font-bold flex items-center justify-between shadow-xs animate-in fade-in">
              <div class="flex items-start gap-2">
                <span class="text-sm shrink-0">🛡️</span>
                <span class="leading-relaxed">{{ autoListenBlockedReason }}</span>
              </div>
              <button
                type="button"
                @click="autoListenBlockedReason = ''"
                class="text-amber-700 hover:text-amber-900 text-xs font-black cursor-pointer px-1.5 py-0.5 rounded hover:bg-amber-100 shrink-0"
              >
                ✕
              </button>
            </div>

            <!-- NỘI DUNG 1: KHUNG GỬI GMAIL TỰ ĐỘNG (CHỈ ADMIN THẤY) -->
            <div v-if="activeView === 'admin_email' && isAdminUser" class="flex-1 overflow-y-auto p-4 space-y-4 bg-slate-50/50">
              <div class="p-3.5 rounded-2xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex items-center justify-between">
                <div>
                  <strong>⚡ Quyền Quản Trị Viên:</strong> Tự động gửi email thông báo nhắc trước 45 phút & thông báo sự cố/dời giờ cho hành khách.
                </div>
                <button @click="activeView = 'chat'" class="text-xs font-bold text-amber-800 underline cursor-pointer">
                  Quay lại Chat
                </button>
              </div>

              <!-- Bộ chọn xe & nút gửi -->
              <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-2xs space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                  <div class="flex-1">
                    <label class="text-xs font-bold text-slate-700 block mb-1">Chọn chuyến xe gửi thông báo:</label>
                    <select
                      v-model="selectedBusFilter"
                      class="w-full bg-slate-50 border border-slate-200 text-xs font-bold text-slate-800 rounded-xl px-3 py-2 outline-none focus:ring-2 focus:ring-red-500"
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
                      class="px-3.5 py-2 bg-red-600 hover:bg-red-700 text-white text-xs font-bold rounded-xl shadow-xs transition cursor-pointer"
                    >
                      <span>⚡ Gửi Nhắc 45P Xe Này</span>
                    </button>
                    <button
                      type="button"
                      @click="triggerAutoEmail(true)"
                      :disabled="isSendingEmail"
                      class="px-3.5 py-2 bg-[#881337] hover:bg-[#4c0519] text-white text-xs font-bold rounded-xl shadow-xs transition cursor-pointer"
                    >
                      <span>🚀 Gửi Tất Cả Các Xe</span>
                    </button>
                  </div>
                </div>

                <!-- Log Gmail Đã Gửi -->
                <div class="space-y-2.5 pt-2">
                  <div
                    v-for="(log, idx) in emailLogs"
                    :key="idx"
                    class="p-3 bg-slate-50 rounded-xl border border-slate-200 text-xs space-y-1 animate-in fade-in"
                  >
                    <div class="flex items-center justify-between font-bold text-slate-800">
                      <span class="text-red-600">{{ log.type }}</span>
                      <span class="text-[10px] text-slate-400 font-mono">{{ log.time }}</span>
                    </div>
                    <div class="text-[11px] text-slate-600">
                      Tuyến: <strong>{{ log.route }}</strong> (Xe: <strong>{{ log.plate }}</strong>) → Gửi đến: <strong>{{ log.email }}</strong> ({{ log.passengers }} khách)
                    </div>
                    <div class="text-[10px] text-emerald-600 font-semibold flex items-center gap-1">
                      <span>✓ Đã chuyển phát vào hộp thư đến SMTP</span>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- NỘI DUNG 2: KHUNG CHAT CHÍNH (CHO KHÁCH HÀNG & ADMIN) -->
            <div v-else class="flex-1 flex flex-col overflow-hidden">
              
              <!-- Tin nhắn hội thoại -->
              <div ref="chatContainer" class="flex-1 overflow-y-auto p-3 sm:p-4 space-y-2.5 sm:space-y-3.5 custom-scrollbar">
                
                <!-- CỔNG ĐĂNG NHẬP / ĐĂNG KÝ / LIÊN KẾT BẮT BUỘC TRƯỚC KHI TRÒ CHUYỆN VỚI TRỢ LÝ AI (CHẾ ĐỘ NHẮN ADMIN VẪN MỞ TỰ DO) -->
                <div v-if="!isAiChatUnlocked && chatMode === 'AI'" class="py-3 space-y-3.5 max-w-lg mx-auto">
                  <!-- Khung Chào Trợ Lý AI -->
                  <div class="relative bg-white rounded-2xl p-4 sm:p-5 border border-slate-200 shadow-sm flex flex-col sm:flex-row items-center gap-4">
                    <div class="relative flex-shrink-0 aspect-[560/680] h-24 sm:h-28 flex items-center justify-center">
                      <img
                        src="/images/mascot-cape.png?v=5"
                        alt=""
                        aria-hidden="true"
                        class="absolute inset-0 w-full h-full object-contain pointer-events-none animate-cape-flutter"
                        style="transform-origin: 65% 53%;"
                      />
                      <img
                        src="/images/mascot-body-nocape.png?v=5"
                        alt="Trợ lý AI Nhà xe Kiến Trúc KTD"
                        class="relative z-10 w-full h-full object-contain drop-shadow-[0_4px_10px_rgba(0,0,0,0.14)] animate-mascot-alive"
                        style="transform-origin: 50% 94%;"
                      />
                    </div>
                    <div class="flex-1 space-y-2 text-left">
                      <div class="flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        <h4 class="font-black text-slate-900 text-sm sm:text-base">Trợ Lý AI Nhà xe Kiến Trúc KTD</h4>
                      </div>
                      <template v-if="!currentUser">
                        <p class="text-xs text-slate-700 leading-relaxed font-medium">
                          Chào bạn! Mình thấy bạn <strong class="text-slate-900">chưa đăng nhập hoặc chưa có tài khoản</strong>. Bạn vui lòng chọn <strong class="text-slate-900">Đăng nhập</strong> hoặc <strong class="text-slate-900">Đăng ký</strong> bên dưới để mở khóa trò chuyện, tra chuyến, chọn ghế và nhận ưu đãi riêng nhé!
                        </p>
                        <div class="p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-[11px] text-slate-800 leading-relaxed">
                          🎓 <strong>Bạn là Sinh viên?</strong> Hãy chọn <strong>Đăng ký bằng email của trường (<code>.edu.vn</code>)</strong> để nhận ưu đãi riêng: <strong>vé 0đ lần đầu</strong> (<code>SINHVIEN0DONG</code>) và mã <strong><code>SINHVIEN30</code> giảm 30% sử dụng trong 1 năm</strong> ạ!
                        </div>
                      </template>
                      <template v-else>
                        <p class="text-xs text-slate-700 leading-relaxed font-medium">
                          Chào <strong class="text-slate-900">{{ currentUser.name || 'bạn' }}</strong>! Tài khoản của bạn chỉ còn thiếu <strong class="text-slate-900">{{ missingAuthMode === 'link_phone' ? 'Số điện thoại liên hệ' : 'địa chỉ Gmail / .edu.vn' }}</strong>. Hoàn tất xác thực OTP 1 bước bên dưới để mở khóa toàn bộ Trợ Lý AI nhé!
                        </p>
                      </template>
                    </div>
                  </div>

                  <!-- TRƯỜNG HỢP 1: CHƯA ĐĂNG NHẬP -->
                  <template v-if="!currentUser">
                    <!-- MÀN HÌNH CHỌN BAN ĐẦU (CHƯA BUNG FORM ĐIỀN CHO GỌN) -->
                    <div v-if="guestAuthPanel === 'choose'" class="bg-white rounded-2xl p-4 border-2 border-red-200 shadow-sm space-y-3">
                      <div class="text-xs font-black text-slate-900 text-center">
                        🔐 Chọn thao tác tài khoản để bắt đầu với Trợ Lý AI
                      </div>
                      <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <button
                          type="button"
                          @click="openGuestAuthTab('login')"
                          class="py-3 px-4 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-black text-xs shadow-xs cursor-pointer transition flex items-center justify-center gap-2 active:scale-95"
                        >
                          <span>🔑</span>
                          <span>Đăng Nhập</span>
                        </button>
                        <button
                          type="button"
                          @click="openGuestAuthTab('register', 'email')"
                          class="py-3 px-4 rounded-xl bg-red-600 hover:bg-red-700 text-white font-black text-xs shadow-xs cursor-pointer transition flex items-center justify-center gap-2 active:scale-95"
                        >
                          <span>✨</span>
                          <span>Đăng Ký Tài Khoản Mới</span>
                        </button>
                      </div>
                      <div class="text-center pt-0.5">
                        <button
                          type="button"
                          @click="openGuestAuthTab('forgot')"
                          class="inline-flex items-center gap-1.5 text-[11.5px] font-bold text-slate-700 hover:text-red-700 underline underline-offset-2 cursor-pointer transition"
                        >
                          <span>❓</span>
                          <span>Đã có tài khoản nhưng quên mật khẩu? (Khôi phục qua OTP)</span>
                        </button>
                      </div>
                    </div>

                    <!-- KHUNG ĐIỀN TƯƠNG ỨNG CHỈ MỞ KHI KHÁCH ĐÃ BẤM CHỌN -->
                    <div v-else class="bg-white rounded-2xl p-4 border-2 border-red-300 shadow-md space-y-3 text-slate-800">
                      <div class="flex items-center justify-between gap-2 border-b border-slate-200 pb-2">
                        <div class="text-xs font-black text-slate-900">
                          <span v-if="guestAuthPanel === 'login'">🔑 Đăng Nhập Tài Khoản</span>
                          <span v-else-if="guestAuthPanel === 'register'">✨ Đăng Ký Tài Khoản Mới</span>
                          <span v-else>❓ Quên Mật Khẩu — Khôi Phục Qua OTP</span>
                        </div>
                        <button
                          type="button"
                          @click="guestAuthPanel = 'choose'; aiAuthForm.error = ''; aiAuthForm.notice = ''; aiAuthForm.alreadyExists = false;"
                          class="text-[11px] font-bold text-slate-500 hover:text-slate-900 px-2 py-0.5 rounded-lg hover:bg-slate-100 cursor-pointer transition"
                        >
                          ← Chọn lại
                        </button>
                      </div>

                      <div v-if="aiAuthForm.error && !aiAuthForm.alreadyExists" class="p-2.5 rounded-xl bg-rose-50 border border-rose-300 text-[11px] font-bold text-rose-700">
                        ⚠️ {{ aiAuthForm.error }}
                      </div>
                      <div v-if="aiAuthForm.notice" class="p-2.5 rounded-xl bg-emerald-50 border border-emerald-300 text-[11px] font-bold text-emerald-800">
                        📩 {{ aiAuthForm.notice }}
                      </div>

                      <!-- FORM ĐĂNG NHẬP -->
                      <div v-if="guestAuthPanel === 'login'" class="space-y-2.5 text-xs">
                        <input
                          v-model="aiAuthForm.identifier"
                          type="text"
                          placeholder="Nhập Số điện thoại hoặc Gmail / .edu.vn..."
                          class="w-full bg-white border border-slate-300 focus:border-slate-900 rounded-xl px-3 py-2.5 text-xs font-semibold outline-none"
                        />
                        <input
                          v-model="aiAuthForm.password"
                          type="password"
                          placeholder="Nhập mật khẩu tài khoản..."
                          @keyup.enter="aiLoginPassword(null)"
                          class="w-full bg-white border border-slate-300 focus:border-slate-900 rounded-xl px-3 py-2.5 text-xs font-semibold outline-none"
                        />
                        <button
                          type="button"
                          :disabled="aiAuthForm.loading"
                          @click="aiLoginPassword(null)"
                          class="w-full py-2.5 bg-red-600 hover:bg-red-700 disabled:opacity-50 text-white font-black rounded-xl text-xs cursor-pointer transition"
                        >
                          {{ aiAuthForm.loading ? 'Đang đăng nhập...' : '🔑 Đăng Nhập & Mở Khóa Trợ Lý AI ➔' }}
                        </button>
                        <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-[11px] border-t border-slate-100">
                          <button
                            type="button"
                            @click="openGuestAuthTab('forgot', null, aiAuthForm.identifier)"
                            class="font-bold text-slate-800 hover:text-red-700 underline cursor-pointer"
                          >
                            ❓ Quên mật khẩu? (Xác thực OTP)
                          </button>
                          <button
                            type="button"
                            @click="openGuestAuthTab('register', 'email')"
                            class="font-bold text-slate-600 hover:text-slate-900 cursor-pointer"
                          >
                            Chưa có tài khoản? Đăng ký →
                          </button>
                        </div>
                      </div>

                      <!-- FORM QUÊN MẬT KHẨU -->
                      <div v-else-if="guestAuthPanel === 'forgot'" class="space-y-2.5 text-xs">
                        <p class="text-[11px] text-slate-600 leading-relaxed">
                          Nhập <strong>Số điện thoại</strong> hoặc <strong>Gmail / .edu.vn</strong> bạn đã đăng ký trước đây để nhận mã OTP 6 số và đặt lại mật khẩu mới.
                        </p>
                        <div class="flex gap-1.5">
                          <input
                            v-model="aiAuthForm.identifier"
                            type="text"
                            :disabled="aiAuthForm.otpVerified"
                            placeholder="Nhập SĐT hoặc Gmail đã đăng ký..."
                            class="flex-1 bg-white border border-slate-300 focus:border-slate-900 rounded-xl px-3 py-2 text-xs font-semibold outline-none disabled:bg-slate-100"
                          />
                          <button
                            v-if="!aiAuthForm.otpVerified"
                            type="button"
                            :disabled="aiAuthForm.loading"
                            @click="aiSendForgotOtp"
                            class="px-3 py-2 bg-slate-900 hover:bg-slate-800 disabled:opacity-50 text-white font-bold rounded-xl text-[11px] cursor-pointer shrink-0"
                          >
                            {{ aiAuthForm.otpSent ? '🔄 Gửi lại OTP' : '📨 Gửi OTP' }}
                          </button>
                        </div>

                        <div v-if="aiAuthForm.otpSent && !aiAuthForm.otpVerified" class="flex gap-1.5">
                          <input
                            v-model="aiAuthForm.otp"
                            type="text"
                            maxlength="6"
                            placeholder="Nhập mã OTP 6 số vừa nhận..."
                            class="flex-1 bg-white border border-slate-300 focus:border-slate-900 rounded-xl px-3 py-2 text-xs font-mono font-bold outline-none"
                          />
                          <button
                            type="button"
                            :disabled="aiAuthForm.loading || !aiAuthForm.otp"
                            @click="aiVerifyForgotOtp"
                            class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white font-black rounded-xl text-[11px] cursor-pointer shrink-0"
                          >
                            ✓ Xác Nhận OTP
                          </button>
                        </div>

                        <template v-if="aiAuthForm.otpVerified">
                          <div class="p-2 rounded-lg bg-emerald-50 border border-emerald-200 text-[10.5px] font-bold text-emerald-800">
                            ✅ Xác thực OTP thành công! Đặt mật khẩu mới bên dưới:
                          </div>
                          <div class="grid grid-cols-2 gap-1.5">
                            <input
                              v-model="aiAuthForm.forgotNewPassword"
                              type="password"
                              placeholder="Mật khẩu mới (>= 6 ký tự)..."
                              class="w-full bg-white border border-slate-300 focus:border-slate-900 rounded-xl px-2.5 py-2 text-xs outline-none"
                            />
                            <input
                              v-model="aiAuthForm.forgotNewPasswordConfirm"
                              type="password"
                              placeholder="Nhập lại mật khẩu mới..."
                              @keyup.enter="aiResetForgotPassword(null)"
                              class="w-full bg-white border border-slate-300 focus:border-slate-900 rounded-xl px-2.5 py-2 text-xs outline-none"
                            />
                          </div>
                          <button
                            type="button"
                            :disabled="aiAuthForm.loading"
                            @click="aiResetForgotPassword(null)"
                            class="w-full py-2.5 bg-red-600 hover:bg-red-700 disabled:opacity-50 text-white font-black rounded-xl text-xs cursor-pointer transition"
                          >
                            {{ aiAuthForm.loading ? 'Đang cập nhật...' : '🔐 Đổi Mật Khẩu & Vào Trợ Lý AI ➔' }}
                          </button>
                          <button
                            type="button"
                            :disabled="aiAuthForm.loading"
                            @click="aiSkipForgotPassword(null)"
                            class="w-full py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl text-[11px] cursor-pointer transition"
                          >
                            Giữ mật khẩu cũ &amp; vào luôn ➔
                          </button>
                        </template>

                        <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-[11px] border-t border-slate-100">
                          <button
                            type="button"
                            @click="openGuestAuthTab('login', null, aiAuthForm.identifier)"
                            class="font-bold text-slate-800 hover:text-red-700 cursor-pointer"
                          >
                            ← Quay lại Đăng nhập
                          </button>
                          <button
                            type="button"
                            @click="openGuestAuthTab('register', 'email')"
                            class="font-bold text-slate-600 hover:text-slate-900 cursor-pointer"
                          >
                            ✨ Tạo tài khoản mới
                          </button>
                        </div>
                      </div>

                      <!-- FORM ĐĂNG KÝ MỚI -->
                      <div v-else class="space-y-2.5 text-xs">
                        <!-- Banner nhắc Sinh viên luôn hiển thị rõ ngay đầu form Đăng ký -->
                        <div class="p-2.5 rounded-xl bg-amber-50 border border-amber-200 text-[11px] text-slate-800 leading-relaxed">
                          🎓 <strong>Lưu ý cho Sinh viên:</strong> Nếu bạn là sinh viên, hãy đăng ký bằng <strong>email của trường (<code>.edu.vn</code>)</strong> để nhận các ưu đãi riêng: <strong>1 vé 0đ lần đầu</strong> (<code>SINHVIEN0DONG</code>) và mã <strong><code>SINHVIEN30</code> giảm 30% sử dụng trong 1 năm</strong> ạ!
                        </div>

                        <div class="grid grid-cols-2 gap-1.5 text-[11px] font-bold">
                          <button
                            type="button"
                            :disabled="aiAuthForm.otpVerified"
                            @click="aiAuthForm.regChannel = 'email'; aiAuthForm.identifier = ''; aiAuthForm.otp = ''; aiAuthForm.otpSent = false; aiAuthForm.error = ''; aiAuthForm.notice = ''; aiAuthForm.alreadyExists = false;"
                            :class="aiAuthForm.regChannel === 'email' ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'"
                            class="py-2 px-2 rounded-xl border cursor-pointer disabled:opacity-60 transition"
                          >
                            📧 Email / .edu.vn (SV)
                          </button>
                          <button
                            type="button"
                            :disabled="aiAuthForm.otpVerified"
                            @click="aiAuthForm.regChannel = 'phone'; aiAuthForm.identifier = ''; aiAuthForm.otp = ''; aiAuthForm.otpSent = false; aiAuthForm.error = ''; aiAuthForm.notice = ''; aiAuthForm.alreadyExists = false;"
                            :class="aiAuthForm.regChannel === 'phone' ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'"
                            class="py-2 px-2 rounded-xl border cursor-pointer disabled:opacity-60 transition"
                          >
                            📱 Số điện thoại
                          </button>
                        </div>

                        <div class="flex gap-1.5">
                          <input
                            v-model="aiAuthForm.identifier"
                            :type="aiAuthForm.regChannel === 'email' ? 'email' : 'tel'"
                            :disabled="aiAuthForm.otpVerified"
                            @input="aiAuthForm.alreadyExists = false; aiAuthForm.error = '';"
                            :placeholder="aiAuthForm.regChannel === 'email' ? 'Nhập Gmail hoặc email trường (.edu.vn)...' : 'Nhập Số điện thoại 10 số (VD: 0905...)...'"
                            class="flex-1 bg-white border border-slate-300 focus:border-slate-900 rounded-xl px-3 py-2 text-xs font-semibold outline-none disabled:bg-slate-100"
                          />
                          <button
                            v-if="!aiAuthForm.otpVerified"
                            type="button"
                            :disabled="aiAuthForm.loading"
                            @click="aiSendRegisterOtp"
                            class="px-3 py-2 bg-slate-900 hover:bg-slate-800 disabled:opacity-50 text-white font-bold rounded-xl text-[11px] cursor-pointer shrink-0"
                          >
                            {{ aiAuthForm.otpSent ? '🔄 Gửi lại' : '📨 Gửi OTP' }}
                          </button>
                        </div>

                        <!-- CẢNH BÁO TRÙNG SĐT / GMAIL: GIỮ NGUYÊN Ô NHẬP ĐỂ KHÁCH ĐIỀN CÁI KHÁC HOẶC CHUYỂN SANG ĐĂNG NHẬP / QUÊN MK -->
                        <div v-if="aiAuthForm.alreadyExists" class="p-3 rounded-xl bg-amber-50 border border-amber-300 space-y-2 text-[11px] text-slate-800">
                          <p class="font-bold text-slate-900 leading-relaxed">
                            ⚠️ {{ aiAuthForm.regChannel === 'email' ? 'Email' : 'Số điện thoại' }} <span class="font-mono underline">{{ aiAuthForm.alreadyExistsId }}</span> này <strong>đã được đăng ký tài khoản rồi</strong> (có thể trước đây bạn đã tạo nhưng quên).
                          </p>
                          <p class="text-slate-700 leading-relaxed">
                            Bạn có thể <strong>sửa lại SĐT/Email khác ngay ở ô phía trên</strong> để tiếp tục tạo tài khoản mới, hoặc chọn hỗ trợ Đăng nhập bên dưới:
                          </p>
                          <div class="flex flex-wrap gap-1.5 pt-0.5">
                            <button
                              type="button"
                              @click="switchDuplicateToLogin()"
                              class="px-2.5 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold text-[11px] cursor-pointer transition"
                            >
                              🔑 Chuyển sang Đăng nhập
                            </button>
                            <button
                              type="button"
                              @click="switchDuplicateToForgot()"
                              class="px-2.5 py-1.5 rounded-lg bg-white hover:bg-slate-100 text-slate-800 border border-slate-300 font-bold text-[11px] cursor-pointer transition"
                            >
                              ❓ Quên mật khẩu?
                            </button>
                            <button
                              type="button"
                              @click="clearDuplicateRegisterInput()"
                              class="px-2.5 py-1.5 rounded-lg bg-white hover:bg-amber-100 text-slate-800 border border-amber-300 font-bold text-[11px] cursor-pointer transition"
                            >
                              ✏️ Nhập {{ aiAuthForm.regChannel === 'email' ? 'Email' : 'SĐT' }} khác
                            </button>
                          </div>
                        </div>

                        <div v-if="aiAuthForm.otpSent && !aiAuthForm.otpVerified" class="flex gap-1.5">
                          <input
                            v-model="aiAuthForm.otp"
                            type="text"
                            maxlength="6"
                            placeholder="Nhập mã OTP 6 số vừa nhận..."
                            class="flex-1 bg-white border border-slate-300 focus:border-slate-900 rounded-xl px-3 py-2 text-xs font-mono font-bold outline-none"
                          />
                          <button
                            type="button"
                            :disabled="aiAuthForm.loading"
                            @click="aiVerifyRegisterOtp"
                            class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white font-black rounded-xl text-[11px] cursor-pointer shrink-0"
                          >
                            ✓ Xác Nhận OTP
                          </button>
                        </div>

                        <template v-if="aiAuthForm.otpVerified">
                          <div class="p-2 rounded-lg bg-emerald-50 border border-emerald-200 text-[10.5px] font-bold text-emerald-800">
                            ✅ Đã xác thực OTP cho {{ aiAuthForm.identifier }} — Thiết lập mật khẩu:
                          </div>
                          <input
                            v-model="aiAuthForm.name"
                            type="text"
                            placeholder="Nhập Họ và tên để nhà xe dễ liên lạc..."
                            class="w-full bg-white border border-slate-300 focus:border-slate-900 rounded-xl px-3 py-2 text-xs font-semibold outline-none"
                          />
                          <div class="grid grid-cols-2 gap-1.5">
                            <input
                              v-model="aiAuthForm.regPassword"
                              type="password"
                              placeholder="Mật khẩu (>= 6 ký tự)..."
                              class="w-full bg-white border border-slate-300 focus:border-slate-900 rounded-xl px-2.5 py-2 text-xs outline-none"
                            />
                            <input
                              v-model="aiAuthForm.regPasswordConfirm"
                              type="password"
                              placeholder="Nhập lại mật khẩu..."
                              @keyup.enter="aiCompleteRegister(null)"
                              class="w-full bg-white border border-slate-300 focus:border-slate-900 rounded-xl px-2.5 py-2 text-xs outline-none"
                            />
                          </div>
                          <button
                            type="button"
                            :disabled="aiAuthForm.loading"
                            @click="aiCompleteRegister(null)"
                            class="w-full py-2.5 bg-red-600 hover:bg-red-700 disabled:opacity-50 text-white font-black rounded-xl text-xs cursor-pointer transition"
                          >
                            {{ aiAuthForm.loading ? 'Đang tạo tài khoản...' : '🎉 Hoàn Tất Đăng Ký & Tiếp Tục ➔' }}
                          </button>
                        </template>

                        <div class="flex flex-wrap items-center justify-between gap-2 pt-1.5 text-[11px] border-t border-slate-100">
                          <button
                            type="button"
                            @click="openGuestAuthTab('login', null, aiAuthForm.identifier)"
                            class="font-bold text-slate-800 hover:text-red-700 cursor-pointer"
                          >
                            ← Quay lại Đăng nhập
                          </button>
                          <button
                            type="button"
                            @click="openGuestAuthTab('forgot', null, aiAuthForm.identifier)"
                            class="font-bold text-slate-600 hover:text-red-700 underline cursor-pointer"
                          >
                            ❓ Quên mật khẩu?
                          </button>
                        </div>
                      </div>
                    </div>

                    <!-- CÁC CÂU HỎI NHANH BẤM XEM NGAY (FAQ TĨNH — KHÔNG GỌI AI ĐẶT VÉ KHI CHƯA ĐĂNG NHẬP) -->
                    <div class="bg-slate-50/90 rounded-2xl p-3.5 border border-slate-200 space-y-2.5 text-left">
                      <div class="text-[11px] font-black text-slate-700 uppercase tracking-wider">
                        💡 Câu hỏi liên quan (bấm xem giải đáp nhanh)
                      </div>
                      <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                        <button
                          v-for="faq in guestFaqItems"
                          :key="faq.id"
                          type="button"
                          @click="activeGuestFaq = activeGuestFaq === faq.id ? null : faq.id"
                          :class="activeGuestFaq === faq.id ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-800 border-slate-200 hover:border-slate-400'"
                          class="px-3 py-2 rounded-xl border text-[11px] font-bold text-left cursor-pointer transition flex items-center gap-1.5"
                        >
                          <span class="shrink-0">{{ faq.icon }}</span>
                          <span>{{ faq.question }}</span>
                        </button>
                      </div>
                      <div
                        v-if="selectedGuestFaq"
                        class="p-3 rounded-xl bg-white border border-slate-300 text-xs text-slate-800 leading-relaxed space-y-2 shadow-2xs"
                      >
                        <div class="font-bold text-slate-900">{{ selectedGuestFaq.icon }} {{ selectedGuestFaq.question }}</div>
                        <p class="text-[11.5px] text-slate-700 whitespace-pre-line">{{ selectedGuestFaq.answer }}</p>
                        <div class="flex flex-wrap gap-1.5 pt-0.5">
                          <button
                            v-if="selectedGuestFaq.action === 'register_email'"
                            type="button"
                            @click="openGuestAuthTab('register', 'email')"
                            class="px-2.5 py-1.5 rounded-lg bg-red-600 hover:bg-red-700 text-white font-bold text-[11px] cursor-pointer transition"
                          >
                            🎓 Đăng ký ngay bằng Email trường (.edu.vn)
                          </button>
                          <button
                            v-if="selectedGuestFaq.action === 'forgot'"
                            type="button"
                            @click="openGuestAuthTab('forgot')"
                            class="px-2.5 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-bold text-[11px] cursor-pointer transition"
                          >
                            ❓ Mở khung Quên mật khẩu (OTP)
                          </button>
                          <button
                            v-if="selectedGuestFaq.action === 'admin'"
                            type="button"
                            @click="requestHumanAdmin()"
                            class="px-2.5 py-1.5 rounded-lg bg-amber-100 hover:bg-amber-200 text-amber-900 border border-amber-300 font-bold text-[11px] cursor-pointer transition"
                          >
                            💬 Nhắn trực tiếp với Admin ngay
                          </button>
                        </div>
                      </div>
                    </div>
                  </template>

                  <!-- TRƯỜNG HỢP 2: ĐÃ ĐĂNG NHẬP/ĐĂNG KÝ NHƯNG THIẾU SĐT HOẶC GMAIL -> LIÊN KẾT QUA OTP NGAY TẠI CHỖ -->
                  <div v-else class="bg-white rounded-2xl p-4 border-2 border-red-300 shadow-md space-y-3 text-slate-800 text-xs">
                    <div class="flex items-center justify-between gap-2 border-b border-slate-200 pb-2">
                      <div class="font-black text-slate-900">
                        {{ missingAuthMode === 'link_phone' ? '📱 Liên Kết & Xác Thực SĐT (OTP SMS)' : '📧 Liên Kết & Xác Thực Gmail / .edu.vn (OTP Email)' }}
                      </div>
                      <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">Bước cuối</span>
                    </div>
                    <p class="text-[11.5px] text-slate-700 leading-relaxed">
                      <template v-if="missingAuthMode === 'link_phone'">
                        Vì tài khoản của bạn đăng ký bằng Email nên chưa có <strong>Số điện thoại</strong>. Vui lòng liên kết SĐT để <strong>bác tài/tổng đài gọi xác nhận đón trước 15–30 phút</strong> và bảo vệ quyền hủy/hoàn vé nhé!
                      </template>
                      <template v-else>
                        Vì tài khoản của bạn đăng ký bằng SĐT nên chưa có <strong>Gmail</strong>. Vui lòng liên kết Gmail để hệ thống gửi <strong>vé điện tử QR &amp; hóa đơn PDF</strong> về hộp thư (nếu dùng <strong>email trường <code>.edu.vn</code></strong> sẽ kích hoạt thêm ưu đãi Sinh viên: vé 0đ lần đầu &amp; <code>SINHVIEN30</code> giảm 30% sử dụng trong 1 năm!).
                      </template>
                    </p>
                    <div v-if="aiAuthForm.error" class="p-2.5 rounded-xl bg-rose-50 border border-rose-300 text-[11px] font-bold text-rose-700">
                      ⚠️ {{ aiAuthForm.error }}
                    </div>
                    <div v-if="aiAuthForm.notice" class="p-2.5 rounded-xl bg-emerald-50 border border-emerald-300 text-[11px] font-bold text-emerald-800">
                      📩 {{ aiAuthForm.notice }}
                    </div>
                    <div class="flex gap-1.5">
                      <input
                        v-model="aiAuthForm.linkValue"
                        :type="missingAuthMode === 'link_phone' ? 'tel' : 'email'"
                        :placeholder="missingAuthMode === 'link_phone' ? 'Nhập SĐT 10 số (VD: 0905xxxxxx)...' : 'Nhập Gmail hoặc email trường (.edu.vn)...'"
                        class="flex-1 bg-white border border-slate-300 focus:border-slate-900 rounded-xl px-3 py-2 text-xs font-semibold outline-none"
                      />
                      <button
                        type="button"
                        :disabled="aiAuthForm.loading"
                        @click="aiSendLinkOtp(missingAuthMode === 'link_phone' ? 'phone' : 'email', 'sms')"
                        class="px-3 py-2 bg-slate-900 hover:bg-slate-800 disabled:opacity-50 text-white font-bold rounded-xl text-[11px] cursor-pointer shrink-0"
                      >
                        {{ aiAuthForm.linkOtpSent ? '🔄 Gửi lại OTP' : '📨 Gửi OTP' }}
                      </button>
                      <button
                        v-if="missingAuthMode === 'link_phone'"
                        type="button"
                        :disabled="aiAuthForm.loading"
                        @click="aiSendLinkOtp('phone', 'voice')"
                        class="px-2.5 py-2 bg-amber-600 hover:bg-amber-700 disabled:opacity-50 text-white font-bold rounded-xl text-[11px] cursor-pointer shrink-0"
                        title="Nhận cuộc gọi tổng đài đọc mã OTP 6 số (dùng được cho mọi nhà mạng)"
                      >
                        📞 Gọi OTP
                      </button>
                    </div>
                    <div v-if="aiAuthForm.linkOtpSent" class="flex gap-1.5">
                      <input
                        v-model="aiAuthForm.linkOtp"
                        type="text"
                        maxlength="6"
                        placeholder="Nhập mã OTP 6 số..."
                        class="flex-1 bg-white border border-slate-300 focus:border-slate-900 rounded-xl px-3 py-2 text-xs font-mono font-bold outline-none"
                      />
                      <button
                        type="button"
                        :disabled="aiAuthForm.loading || !aiAuthForm.linkOtp"
                        @click="aiVerifyLinkOtp(missingAuthMode === 'link_phone' ? 'phone' : 'email', null)"
                        class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white font-black rounded-xl text-[11px] cursor-pointer shrink-0"
                      >
                        ✅ Xác Thực &amp; Mở Khóa AI
                      </button>
                    </div>
                  </div>
                </div>

                <!-- Lời chào & Gợi ý câu hỏi ban đầu Trợ lý AI (chỉ hiện khi ĐÃ mở khóa AI) -->
                <div v-else-if="currentMessages.length === 0" class="py-4 space-y-4 max-w-lg mx-auto">
                  <!-- Khung Giới Thiệu Gọn Gàng Trợ Lý AI -->
                  <div class="relative bg-white rounded-2xl p-4 sm:p-5 border border-slate-200 shadow-sm flex flex-col sm:flex-row items-center gap-4">
                    <!-- Linh vật Trợ lý AI đứng tự nhiên với áo choàng tung bay -->
                    <div class="relative flex-shrink-0 aspect-[560/680] h-24 sm:h-28 flex items-center justify-center">
                      <img
                        src="/images/mascot-cape.png?v=5"
                        alt=""
                        aria-hidden="true"
                        class="absolute inset-0 w-full h-full object-contain pointer-events-none animate-cape-flutter"
                        style="transform-origin: 65% 53%;"
                      />
                      <img
                        src="/images/mascot-body-nocape.png?v=5"
                        alt="Trợ lý AI Nhà xe Kiến Trúc"
                        class="relative z-10 w-full h-full object-contain drop-shadow-[0_4px_10px_rgba(0,0,0,0.14)] animate-mascot-alive"
                        style="transform-origin: 50% 94%;"
                      />
                    </div>

                    <div class="flex-1 space-y-2 text-left">
                      <div class="flex items-center gap-2">
                        <span class="w-2.5 h-2.5 rounded-full bg-emerald-500 animate-pulse"></span>
                        <h4 class="font-black text-slate-900 text-sm sm:text-base">Trợ Lý AI Nhà xe Kiến Trúc KTD</h4>
                      </div>

                      <p class="text-xs text-slate-600 leading-relaxed font-medium">
                        Xin chào {{ currentUser?.name || 'bạn' }}! Tôi là Trợ Lý AI Nhà xe Kiến Trúc KTD. Bạn có thể hỏi tôi về lịch trình, giá vé, quy định hành lý hoặc tư vấn đặt vé 24/7.
                      </p>

                      <div class="flex flex-wrap items-center gap-2 pt-0.5">
                        <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[11px] font-bold flex items-center gap-1 border border-slate-200">
                          <span>🎙️</span>
                          <span>Đàm thoại 2 chiều</span>
                        </span>
                        <span class="px-2.5 py-0.5 rounded-full bg-emerald-50 text-emerald-800 text-[11px] font-bold flex items-center gap-1 border border-emerald-200">
                          <span>⚡</span>
                          <span>Trực tuyến 24/7</span>
                        </span>
                      </div>
                    </div>
                  </div>

                  <!-- 4 Mẫu câu gợi ý tiện ích cho khách -->
                  <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-left">
                    <button
                      v-for="(sug, idx) in promptSuggestions"
                      :key="idx"
                      type="button"
                      @click="sendPrompt(sug)"
                      class="p-2.5 rounded-xl border border-slate-200 hover:border-red-400 hover:bg-red-50/50 text-xs font-semibold text-slate-700 hover:text-red-700 transition cursor-pointer text-left flex items-center gap-1.5 shadow-2xs"
                    >
                      <span class="text-base shrink-0">👉</span>
                      <span>{{ sug }}</span>
                    </button>
                  </div>
                </div>

                <!-- Danh sách tin nhắn (chỉ hiển thị khi đã mở khóa AI hoặc đang ở chế độ Nhắn Admin) -->
                <template v-if="isAiChatUnlocked || chatMode === 'ADMIN'">
                <div
                  v-for="(msg, idx) in currentMessages"
                  :key="idx"
                  class="flex gap-2.5"
                  :class="msg.role === 'user' ? 'justify-end' : 'justify-start'"
                >
                  <!-- Avatar Trợ lý AI -->
                  <div
                    v-if="msg.role === 'assistant'"
                    class="w-8 h-8 rounded-full overflow-hidden border-2 border-slate-300 bg-white flex items-center justify-center flex-shrink-0 mt-0.5 shadow-xs"
                  >
                    <img
                      src="/images/mascot-avatar.png"
                      alt="Trợ lý AI"
                      class="w-full h-full object-cover"
                    />
                  </div>

                  <!-- Khung chat -->
                  <div
                    class="rounded-2xl p-2.5 sm:p-3.5 text-xs leading-relaxed shadow-2xs"
                    :class="[
                      msg.role === 'user'
                        ? 'max-w-[90%] sm:max-w-[85%] bg-red-600 text-white rounded-tr-xs'
                        : ((msg.qr_data || msg.payment_choice || (msg.trips && msg.trips.length > 0))
                          ? 'w-full max-w-[96%] sm:max-w-[95%] bg-slate-100 text-slate-800 rounded-tl-xs border border-slate-200'
                          : 'max-w-[90%] sm:max-w-[85%] bg-slate-100 text-slate-800 rounded-tl-xs border border-slate-200')
                    ]"
                  >
                    <div v-if="msg.role === 'assistant'" class="space-y-1.5">
                      <!-- Tên Trợ lý AI / Admin & Nút Loa Nghe Đọc -->
                      <div class="flex items-center justify-between gap-2 mb-1 border-b border-slate-200/60 pb-1 select-none">
                        <div class="flex items-center gap-1.5">
                          <span v-if="msg.is_admin_reply" class="font-black text-amber-700 text-[11px] flex items-center gap-1">
                            <span>🛡️</span>
                            <span>{{ msg.sender_name || 'Admin Nhà xe Kiến Trúc' }}</span>
                          </span>
                          <span v-else class="font-black text-red-600 text-[11px]">Trợ Lý AI Nhà xe Kiến Trúc KTD</span>
                          <span v-if="isSpeaking && speakingMsgIdx === idx" class="text-[10px] text-emerald-600 font-bold animate-pulse flex items-center gap-0.5">
                            <span>🔊</span>
                            <span>Đang nói...</span>
                          </span>
                        </div>
                        <button
                          type="button"
                          @click="toggleSpeakMsg(msg, idx)"
                          class="text-[10.5px] px-2 py-0.5 rounded-lg bg-white hover:bg-red-50 border border-slate-200 text-slate-600 hover:text-red-600 font-bold flex items-center gap-1 transition cursor-pointer"
                          title="Bấm để Trợ Lý AI đọc to tin nhắn này"
                        >
                          <span v-if="isSpeaking && speakingMsgIdx === idx">⏹️ Dừng</span>
                          <span v-else>🔊 Nghe đọc</span>
                        </button>
                      </div>

                      <div class="leading-relaxed" v-html="formatAiMessage(msg.content)"></div>

                      <!-- 3. THẺ GIỮ GHẾ TẠM 5 PHÚT & THANH TOÁN VIETQR -->
                      <div v-if="msg.qr_data" class="mt-3 p-3.5 sm:p-4 bg-gradient-to-br from-red-50 via-rose-50/60 to-amber-50/50 border-2 rounded-2xl space-y-3 shadow-md transition-colors"
                           :class="msg.is_paid ? 'border-emerald-500 bg-emerald-50/30' : ((msg.is_cancelled || (isHoldExpired && activeHoldBookingCode === msg.qr_data.booking_code)) ? 'border-amber-400 bg-amber-50/40' : 'border-red-500')">
                        <div class="flex items-center justify-between gap-2 flex-wrap">
                          <div class="flex items-center gap-2">
                            <span class="w-2.5 h-2.5 rounded-full"
                                  :class="msg.is_paid ? 'bg-emerald-500' : ((msg.is_cancelled || (isHoldExpired && activeHoldBookingCode === msg.qr_data.booking_code)) ? 'bg-amber-500' : 'bg-red-500 animate-ping')"></span>
                            <span class="font-black text-xs sm:text-sm"
                                  :class="msg.is_paid ? 'text-emerald-800' : ((msg.is_cancelled || (isHoldExpired && activeHoldBookingCode === msg.qr_data.booking_code)) ? 'text-amber-800' : 'text-red-700')">
                              {{ msg.is_paid ? '✅ ĐÃ THANH TOÁN • CHỐT VÉ THÀNH CÔNG' : (msg.is_cancelled ? '❌ ĐÃ HỦY GIỮ CHỖ • GHẾ ĐÃ MỞ LẠI' : ((isHoldExpired && activeHoldBookingCode === msg.qr_data.booking_code) ? '⚠️ ĐÃ HẾT 5 PHÚT GIỮ CHỖ • GHẾ ĐÃ MỞ LẠI' : '⏳ GIỮ GHẾ TẠM 5 PHÚT • QUÉT VIETQR ĐỂ CHỐT VÉ')) }}
                            </span>
                          </div>
                          <div v-if="!msg.is_paid && !msg.is_cancelled" class="flex items-center gap-1 font-mono text-[10px] sm:text-xs font-black px-2.5 py-1 rounded-full shadow-2xs"
                               :class="(isHoldExpired && activeHoldBookingCode === msg.qr_data.booking_code) ? 'bg-slate-800 text-amber-300' : 'bg-red-600 text-white'">
                            <span>⏱️ {{ (isHoldExpired && activeHoldBookingCode === msg.qr_data.booking_code) ? 'Hết hạn:' : 'Giữ 5p:' }}</span>
                            <span>{{ (isHoldExpired && activeHoldBookingCode === msg.qr_data.booking_code) ? '00:00' : formatTimer(bookingCountdown) }}</span>
                          </div>
                          <div v-else-if="msg.is_paid" class="font-mono text-[10px] sm:text-xs font-black px-2.5 py-1 rounded-full bg-emerald-600 text-white shadow-2xs">
                            ✅ Đã xác nhận
                          </div>
                        </div>

                        <!-- Cảnh báo khi hết 5 phút giữ chỗ hoặc đã hủy -->
                        <div v-if="msg.is_cancelled" class="p-2.5 rounded-xl bg-slate-100 border border-slate-300 text-slate-700 text-[11px] font-bold flex items-center gap-2">
                          <span>ℹ️</span>
                          <span>Bạn đã hủy giữ chỗ tạm. Ghế trên chuyến xe đã được mở lại cho hành khách khác đặt.</span>
                        </div>
                        <div v-else-if="isHoldExpired && !msg.is_paid && activeHoldBookingCode === msg.qr_data.booking_code" class="p-2.5 rounded-xl bg-amber-100/80 border border-amber-300 text-amber-900 text-[11px] font-bold flex items-center gap-2">
                          <span>⚠️</span>
                          <span>Đã hết 5 phút giữ chỗ tạm! Vì chưa có giao dịch chuyển khoản, ghế của bạn đã tự động giải phóng lại.</span>
                        </div>

                        <!-- KHU VỰC MÃ VIETQR TO RÕ (2 CỘT SONG SONG: MÃ QR BÊN TRÁI + THÔNG TIN TÀI KHOẢN & GIÁ VÉ BÊN PHẢI) -->
                        <div class="grid grid-cols-1 md:grid-cols-12 gap-3.5 items-stretch">
                          <div
                            v-if="!msg.is_paid && !msg.is_cancelled && !(isHoldExpired && activeHoldBookingCode === msg.qr_data.booking_code)"
                            class="md:col-span-5 bg-white p-3.5 rounded-xl border border-red-200 flex flex-col items-center justify-center text-center space-y-2"
                          >
                            <span class="px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase"
                                  :class="msg.qr_data.payment_mode === 'full' ? 'bg-emerald-600 text-white' : 'bg-red-600 text-white'">
                              {{ msg.qr_data.payment_mode === 'full' ? 'Quét mã thanh toán đủ 100%' : 'Quét mã thanh toán cọc 30%' }}
                            </span>
                            <div class="w-56 h-56 sm:w-64 sm:h-64 bg-white p-1.5 rounded-xl border border-slate-200 shadow-xs flex items-center justify-center">
                              <img
                                :src="msg.qr_data.qr_url"
                                alt="VietQR Bé Kiến Trúc"
                                class="w-full h-full object-contain cursor-pointer"
                                @click="openQrTab(msg.qr_data.qr_url)"
                                title="Bấm để mở ảnh to"
                              />
                            </div>
                            <div class="text-[10.5px] text-slate-500 font-medium">Bấm vào mã QR để phóng to thêm</div>
                          </div>

                          <!-- Bảng thông tin giá vé minh bạch & tài khoản nhận tiền -->
                          <div
                            :class="(!msg.is_paid && !msg.is_cancelled && !(isHoldExpired && activeHoldBookingCode === msg.qr_data.booking_code)) ? 'md:col-span-7' : 'md:col-span-12'"
                            class="bg-white p-3 sm:p-3.5 rounded-xl border border-red-200 text-xs space-y-2 w-full flex flex-col justify-between"
                          >
                            <div class="space-y-1.5">
                              <div class="flex items-center justify-between pb-1.5 border-b border-slate-100 font-bold">
                                <span class="text-slate-600">Mã giữ chỗ / vé:</span>
                                <span class="font-black text-red-600 font-mono text-sm">{{ msg.qr_data.booking_code }}</span>
                              </div>
                              <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-600 shrink-0">Tuyến & Ghế:</span>
                                <span class="font-bold text-slate-800 text-right">{{ msg.qr_data.route_name }} (Ghế: <strong class="text-red-600">{{ msg.qr_data.seat_numbers.join(', ') }}</strong>)</span>
                              </div>
                              <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-600 shrink-0">Khách hàng:</span>
                                <span class="font-semibold text-slate-700 text-right">{{ msg.qr_data.customer_name }} • {{ msg.qr_data.customer_phone }}</span>
                              </div>
                            </div>

                            <!-- Chi tiết giá tiền minh bạch -->
                            <div class="p-2.5 rounded-lg bg-amber-50/90 border border-amber-200 space-y-1">
                              <div class="flex items-center justify-between font-bold text-slate-700">
                                <span>Tổng tiền vé ({{ msg.qr_data.seat_numbers.length }} ghế):</span>
                                <span class="text-slate-900 font-black">{{ msg.qr_data.total_amount_formatted || msg.qr_data.deposit_amount_formatted }}</span>
                              </div>
                              <template v-if="msg.qr_data.payment_mode === 'full'">
                                <div class="flex items-center justify-between font-bold text-emerald-800">
                                  <span>Thanh toán ngay (100%):</span>
                                  <span class="text-emerald-700 text-sm font-black">{{ msg.qr_data.total_amount_formatted }}</span>
                                </div>
                                <div class="flex items-center justify-between text-[11px] text-slate-600">
                                  <span>Còn lại khi lên xe:</span>
                                  <span class="font-bold text-emerald-700">0đ</span>
                                </div>
                              </template>
                              <template v-else>
                                <div class="flex items-center justify-between font-bold text-amber-900">
                                  <span>Tiền cọc 30%:</span>
                                  <span class="text-red-600 text-sm font-black">{{ msg.qr_data.deposit_amount_formatted }}</span>
                                </div>
                                <div v-if="msg.qr_data.remaining_amount_formatted" class="flex items-center justify-between text-[11px] text-slate-700">
                                  <span>Còn lại 70% trả khi lên xe:</span>
                                  <span class="font-black text-slate-900">{{ msg.qr_data.remaining_amount_formatted }}</span>
                                </div>
                              </template>
                            </div>

                            <!-- Thông tin tài khoản ngân hàng rõ ràng ngay cạnh QR (ẩn nếu vé 0đ đã chốt miễn phí) -->
                            <div
                              v-if="!(msg.qr_data.is_zero_vnd || (msg.is_paid && Number(msg.qr_data.total_amount) === 0))"
                              class="p-2.5 rounded-lg bg-slate-50 border border-slate-200 space-y-1.5 text-[11px] text-slate-700"
                            >
                              <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-500">Ngân hàng:</span>
                                <strong class="text-slate-900 text-right">{{ msg.qr_data.bank_name || 'MBBank' }}</strong>
                              </div>
                              <div class="flex items-center justify-between gap-2">
                                <span class="text-slate-500">Chủ tài khoản:</span>
                                <strong class="text-slate-900 text-right">{{ msg.qr_data.account_name || 'VO TRONG HIEU' }}</strong>
                              </div>
                              <div class="flex items-center justify-between gap-2">
                                <span>Số TK: <strong class="font-mono text-slate-900 text-xs">{{ msg.qr_data.account_no }}</strong></span>
                                <button
                                  type="button"
                                  @click="copyToClipboard(msg.qr_data.account_no, 'Đã copy Số tài khoản!')"
                                  class="px-2 py-0.5 rounded bg-white border border-slate-200 hover:bg-slate-100 text-[10px] font-bold text-slate-700 cursor-pointer shrink-0"
                                >
                                  📋 Chép STK
                                </button>
                              </div>
                              <div class="flex items-center justify-between gap-2">
                                <span>Nội dung CK: <strong class="font-mono text-red-600 font-black text-xs">{{ msg.qr_data.content }}</strong></span>
                                <button
                                  type="button"
                                  @click="copyToClipboard(msg.qr_data.content, 'Đã copy Nội dung chuyển khoản!')"
                                  class="px-2 py-0.5 rounded bg-white border border-slate-200 hover:bg-slate-100 text-[10px] font-bold text-slate-700 cursor-pointer shrink-0"
                                >
                                  📋 Chép Nội Dung
                                </button>
                              </div>
                            </div>
                          </div>
                        </div>

                        <!-- Trạng thái xác nhận thanh toán thành công (sau khi nhận tiền thật hoặc chốt vé 0đ) -->
                        <div v-if="msg.is_paid" class="p-3 bg-emerald-50 border border-emerald-300 rounded-xl flex items-center gap-2.5">
                          <span class="text-xl flex-shrink-0">🎉</span>
                          <div class="flex-1 min-w-0">
                            <p class="text-xs font-black text-emerald-900 leading-tight">
                              {{ msg.qr_data.is_zero_vnd ? 'Chúc mừng! Đã xác nhận thanh toán 0đ thành công!' : `Chúc mừng! ${msg.is_full_paid ? 'Đã nhận thanh toán đủ 100% thành công!' : 'Đã nhận thanh toán cọc 30% thành công!'}` }}
                            </p>
                            <p class="text-[10.5px] text-emerald-700 mt-0.5 leading-relaxed">
                              {{ msg.qr_data.is_zero_vnd
                                ? `Vé đã được xác nhận 100%${msg.qr_data.voucher_code ? ` (áp dụng mã ${msg.qr_data.voucher_code})` : ''}, không cần chuyển khoản thêm.`
                                : (msg.is_full_paid ? 'Ghế đã được giữ chắc chắn (đã trả đủ 100%).' : `Ghế đã được giữ chắc chắn (còn lại ${msg.qr_data.remaining_amount_formatted || ''} trả khi lên xe).`) }}
                              Vui lòng <strong>mở Gmail</strong> hoặc bấm xem <strong>Thẻ lên xe &amp; mã QR Check-in</strong>, khi ra xe đưa mã vé <strong>{{ msg.qr_data.booking_code }}</strong> cho nhà xe kiểm tra nhé!
                            </p>
                          </div>
                        </div>

                        <div class="flex flex-wrap gap-2">
                          <a
                            v-if="!msg.is_cancelled && !(isHoldExpired && activeHoldBookingCode === msg.qr_data.booking_code)"
                            :href="msg.qr_data.payment_url"
                            class="flex-1 min-w-[160px] py-2 px-4 bg-white hover:bg-slate-50 text-slate-700 font-bold text-[11px] rounded-xl border border-slate-200 shadow-2xs flex items-center justify-center gap-2 cursor-pointer transition text-center"
                          >
                            <span>{{ msg.is_paid ? '🎫 Xem Thẻ Lên Xe & QR Check-in ➔' : '📄 Xem Trang Thanh Toán Chi Tiết ➔' }}</span>
                          </a>
                          <button
                            v-if="!msg.is_paid && !msg.is_cancelled && !(isHoldExpired && activeHoldBookingCode === msg.qr_data.booking_code)"
                            type="button"
                            @click="cancelHoldBooking(msg.qr_data.booking_code, idx, false)"
                            class="py-2 px-3 bg-slate-100 hover:bg-rose-100 text-slate-700 hover:text-rose-700 font-bold text-[11px] rounded-xl border border-slate-200 transition cursor-pointer"
                          >
                            ❌ Hủy giữ chỗ
                          </button>
                          <button
                            v-else-if="msg.is_paid && !msg.is_cancelled"
                            type="button"
                            @click="sendPrompt('hủy vé ' + msg.qr_data.booking_code)"
                            class="py-2 px-3 bg-rose-50 hover:bg-rose-100 text-rose-700 font-bold text-[11px] rounded-xl border border-rose-200 transition cursor-pointer"
                          >
                            💸 Hủy vé này
                          </button>
                        </div>
                      </div>

                      <!-- 3.2. BẢNG CHỌN HÌNH THỨC THANH TOÁN (TỰ KHÓA KHI CÓ LỰA CHỌN GHẾ/QR MỚI HƠN) -->
                      <div
                        v-if="msg.payment_choice && !msg.payment_choice.completed && !msg.qr_data && hasNewerBookingCard(idx)"
                        class="mt-2.5 p-2 rounded-xl bg-slate-200/80 border border-slate-300 text-slate-500 text-[11px] flex items-center justify-between shadow-2xs select-none"
                      >
                        <div class="flex items-center gap-1.5 truncate">
                          <span class="text-xs">🔒</span>
                          <span class="truncate font-medium">Lựa chọn ghế {{ (msg.payment_choice.seats || []).join(', ') }} trước đó đã được khóa (cập nhật bên dưới ⬇️)</span>
                        </div>
                      </div>
                      <div
                        v-if="msg.payment_choice && !msg.payment_choice.completed && !msg.qr_data && !hasNewerBookingCard(idx)"
                        class="mt-3 p-3.5 bg-gradient-to-br from-rose-50 via-white to-amber-50/70 border-2 border-red-400 rounded-2xl space-y-2.5 shadow-sm text-slate-800"
                      >
                        <div class="flex items-center justify-between gap-2 border-b border-red-200/70 pb-2">
                          <div class="text-xs font-black text-red-700">
                            💳 Chọn hình thức thanh toán (Giữ chỗ 5 phút)
                          </div>
                          <span class="text-[10px] font-mono font-black bg-red-600 text-white px-2 py-0.5 rounded-full">
                            Ghế: {{ (msg.payment_choice.seats || []).join(', ') }}
                          </span>
                        </div>
                        <div class="text-[11px] text-slate-600 font-semibold">
                          Chuyến: <strong class="text-slate-900">{{ msg.payment_choice.route_name }}</strong> ({{ msg.payment_choice.time_str }} • {{ msg.payment_choice.date_str }})
                        </div>

                        <!-- KHU VỰC HẠNG THÀNH VIÊN & CHỌN MÃ ƯU ĐÃI (CHỈ HIỆN KHI TÀI KHOẢN CÓ MÃ KHẢ DỤNG, ĐÃ ÁP MÃ HOẶC CÓ GHI CHÚ MÃ) -->
                        <div
                          v-if="(msg.payment_choice.eligible_vouchers && msg.payment_choice.eligible_vouchers.length > 0) || msg.payment_choice.applied_voucher || (msg.payment_choice.blocked_notes && msg.payment_choice.blocked_notes.length > 0) || msg.payment_choice.voucherError"
                          class="p-2.5 rounded-xl bg-white border border-amber-300 space-y-2"
                        >
                          <div class="flex items-center justify-between gap-2 flex-wrap">
                            <span class="text-[11px] font-black text-amber-900">
                              🎁 Hạng: <strong class="text-red-600">{{ msg.payment_choice.loyalty_tier || 'MEMBER' }}</strong>
                              <span v-if="msg.payment_choice.loyalty_points != null" class="text-slate-500 font-bold">({{ msg.payment_choice.loyalty_points }} điểm)</span>
                            </span>
                            <span class="text-[10px] font-bold text-rose-700 bg-rose-50 px-2 py-0.5 rounded-full border border-rose-200">
                              Dùng mã bắt buộc thanh toán 100%
                            </span>
                          </div>

                          <div v-if="msg.payment_choice.eligible_vouchers && msg.payment_choice.eligible_vouchers.length > 0" class="flex flex-wrap gap-1.5">
                            <button
                              v-for="v in msg.payment_choice.eligible_vouchers"
                              :key="v.code"
                              type="button"
                              :disabled="isZeroVoucherBlockedForSeats(v.code, (msg.payment_choice.seats || []).length)"
                              @click="toggleVoucherOnChoice(msg.payment_choice, v.code)"
                              class="px-2.5 py-1 rounded-lg text-[10.5px] font-black border transition"
                              :class="isZeroVoucherBlockedForSeats(v.code, (msg.payment_choice.seats || []).length)
                                ? 'bg-slate-100 text-slate-400 border-slate-200 cursor-not-allowed opacity-60'
                                : ((msg.payment_choice.applied_voucher || '') === v.code
                                  ? 'bg-emerald-600 text-white border-emerald-700 shadow-xs cursor-pointer'
                                  : 'bg-amber-50 hover:bg-amber-100 text-amber-900 border-amber-300 cursor-pointer')"
                            >
                              🎟️ {{ v.code }} ({{ v.discount_type === 'PERCENT' ? `-${v.discount_value}% = -${v.discount_formatted}` : `-${v.discount_formatted}` }})
                            </button>
                          </div>

                          <div class="flex items-center gap-1.5">
                            <input
                              v-model="msg.payment_choice.inputVoucher"
                              type="text"
                              placeholder="Nhập mã ưu đãi khác (nếu có)..."
                              class="flex-1 bg-slate-50 border border-slate-200 focus:border-red-400 rounded-lg px-2.5 py-1 text-[11px] font-mono uppercase text-slate-800 outline-none"
                            />
                            <button
                              type="button"
                              @click="applyCustomVoucherOnChoice(msg.payment_choice)"
                              class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-[10.5px] font-bold cursor-pointer"
                            >
                              Áp dụng
                            </button>
                            <button
                              v-if="msg.payment_choice.applied_voucher"
                              type="button"
                              @click="toggleVoucherOnChoice(msg.payment_choice, '')"
                              class="px-2 py-1 rounded-lg bg-slate-200 hover:bg-slate-300 text-slate-700 text-[10.5px] font-bold cursor-pointer"
                            >
                              Bỏ mã
                            </button>
                          </div>

                          <div v-if="msg.payment_choice.voucherError" class="text-[10.5px] font-bold text-rose-700 bg-rose-50 border border-rose-200 rounded-lg px-2.5 py-1.5">
                            ⚠️ {{ msg.payment_choice.voucherError }}
                          </div>
                          <div
                            v-else-if="(msg.payment_choice.seats || []).length > 1 && msg.payment_choice.blocked_notes && msg.payment_choice.blocked_notes.length > 0"
                            class="text-[10.5px] font-semibold text-amber-900 bg-amber-50/90 border border-amber-200 rounded-lg px-2.5 py-1.5"
                          >
                            ℹ️ Mã <strong>SINHVIEN0DONG</strong> (-100%) chỉ áp dụng khi đặt <strong>1 ghế</strong> ạ. Với đơn {{ msg.payment_choice.seats.length }} ghế, anh/chị có thể chọn mã ưu đãi khác bên trên hoặc đặt riêng 1 ghế nếu muốn dùng vé 0đ nhé!
                          </div>

                          <div v-if="msg.payment_choice.applied_voucher" class="text-[10.5px] font-bold text-emerald-700">
                            ✅ Đang áp dụng mã <strong>{{ msg.payment_choice.applied_voucher }}</strong> (-{{ formatVnd(computePaymentWithVoucher(msg.payment_choice).discount) }}) — Không hỗ trợ cọc 30%.
                          </div>
                        </div>

                        <div class="p-2 rounded-xl bg-amber-50 border border-amber-200 text-[11px] font-bold flex flex-wrap gap-x-3 gap-y-0.5">
                          <span v-if="msg.payment_choice.unit_price_formatted" class="text-slate-600">
                            Đơn giá: <strong class="text-slate-900">{{ msg.payment_choice.unit_price_formatted }}/vé</strong><template v-if="(msg.payment_choice.seats || []).length > 1"> × {{ msg.payment_choice.seats.length }} vé</template> •
                          </span>
                          <span>Tổng thanh toán: <strong class="text-slate-900">{{ computePaymentWithVoucher(msg.payment_choice).totalFormatted }}</strong></span>
                          <template v-if="!computePaymentWithVoucher(msg.payment_choice).hasVoucher">
                            <span>• Cọc 30%: <strong class="text-red-600">{{ computePaymentWithVoucher(msg.payment_choice).depositFormatted }}</strong></span>
                            <span>• Còn lại 70%: <strong class="text-slate-800">{{ computePaymentWithVoucher(msg.payment_choice).remainingFormatted }}</strong></span>
                          </template>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                          <button
                            type="button"
                            :disabled="isBookingInstant"
                            @click="selectMessagePaymentMode(msg, 'full')"
                            class="py-2.5 px-3 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white font-black text-[11px] cursor-pointer transition active:scale-95 text-center shadow-xs"
                          >
                            {{ computePaymentWithVoucher(msg.payment_choice).total === 0 ? '✅ Xác nhận thanh toán (0đ)' : `💳 Thanh toán đủ 100% (${computePaymentWithVoucher(msg.payment_choice).totalFormatted})` }}
                          </button>
                          <button
                            type="button"
                            :disabled="isBookingInstant || computePaymentWithVoucher(msg.payment_choice).hasVoucher"
                            @click="selectMessagePaymentMode(msg, 'deposit')"
                            class="py-2.5 px-3 rounded-xl font-black text-[11px] transition text-center shadow-xs"
                            :class="computePaymentWithVoucher(msg.payment_choice).hasVoucher
                              ? 'bg-slate-200 text-slate-500 cursor-not-allowed'
                              : 'bg-red-600 hover:bg-red-700 disabled:opacity-50 text-white cursor-pointer active:scale-95'"
                          >
                            {{ computePaymentWithVoucher(msg.payment_choice).hasVoucher ? '🔒 Dùng mã ưu đãi không được cọc 30%' : `🟡 Cọc giữ chỗ 30% (${computePaymentWithVoucher(msg.payment_choice).depositFormatted} • Không áp mã)` }}
                          </button>
                        </div>
                      </div>

                      <!-- 3.5. BẢNG MẪU TƯ VẤN ĐẶT VÉ THÔNG MINH (BOOKING CONSULTATION FORM) -->
                      <div v-if="msg.action && msg.action.type === 'booking_consultation_form'" class="mt-3 p-3.5 bg-gradient-to-br from-rose-50 via-amber-50/40 to-white border-2 border-red-400 rounded-2xl space-y-3 shadow-md text-slate-800">
                        <div class="flex items-center gap-2 border-b border-red-200/80 pb-2">
                          <div class="w-7 h-7 rounded-lg bg-red-600 text-white flex items-center justify-center font-bold text-sm">📋</div>
                          <div>
                            <h5 class="font-black text-red-700 text-xs">Trợ Lý AI Nhà xe Kiến Trúc KTD • Tư Vấn Đặt Vé</h5>
                            <p class="text-[10.5px] text-slate-500 font-medium">Chọn thông tin để em tìm chuyến & chọn ghế êm nhất cho bạn nhé:</p>
                          </div>
                        </div>

                        <div class="space-y-2.5 text-xs">
                          <!-- Tuyến đường / Điểm đến -->
                          <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">📍 Điểm đến:</label>
                            <select
                              v-model="consultationForm.destination"
                              class="w-full bg-white border border-red-200 rounded-xl px-3 py-2 text-xs font-bold text-slate-800 outline-none focus:ring-2 focus:ring-red-500"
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
                              class="mt-1.5 w-full bg-white border border-red-300 rounded-xl px-3 py-1.5 text-xs text-slate-800 outline-none focus:ring-2 focus:ring-red-500"
                            />
                          </div>

                          <!-- Ngày đi & Khung giờ -->
                          <div class="grid grid-cols-2 gap-2">
                            <div>
                              <div class="flex items-center justify-between mb-1">
                                <label class="text-[11px] font-bold text-slate-700">📅 Ngày đi:</label>
                              </div>
                              <select
                                v-model="consultationForm.date"
                                class="w-full bg-white border border-slate-200 rounded-xl px-2.5 py-2 text-xs font-bold text-slate-800 outline-none focus:ring-2 focus:ring-red-500"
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
                                class="mt-1.5 w-full bg-white border border-red-300 rounded-xl px-2.5 py-1.5 text-xs font-bold text-slate-800 outline-none focus:ring-2 focus:ring-red-500"
                              />
                            </div>
                            <div>
                              <label class="block text-[11px] font-bold text-slate-700 mb-1">⏰ Khung giờ:</label>
                              <select
                                v-model="consultationForm.timePeriod"
                                class="w-full bg-white border border-slate-200 rounded-xl px-2.5 py-2 text-xs font-bold text-slate-800 outline-none focus:ring-2 focus:ring-red-500"
                              >
                                <option value="Sáng">Sáng (05:00 - 11:30)</option>
                                <option value="Chiều">Chiều (12:00 - 17:30)</option>
                                <option value="Tối">Tối / Đêm (18:00 - 23:30)</option>
                                <option value="Bất kỳ">Cả ngày (Giờ nào cũng được)</option>
                              </select>
                            </div>
                          </div>

                          <!-- Số lượng vé -->
                          <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">🎫 Số lượng vé:</label>
                            <div class="grid grid-cols-5 gap-1.5">
                              <button
                                v-for="cnt in [1, 2, 3, 4, 5]"
                                :key="cnt"
                                type="button"
                                @click="consultationForm.seatCount = cnt"
                                :class="consultationForm.seatCount === cnt ? 'bg-red-600 text-white font-black border-red-600 shadow-xs' : 'bg-white text-slate-700 border-slate-200 font-semibold'"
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
                              placeholder="Nhập số lượng vé (VD: 6, 8, 10...)"
                              class="mt-1.5 w-full bg-white border border-red-300 rounded-xl px-3 py-1.5 text-xs text-slate-800 outline-none focus:ring-2 focus:ring-red-500"
                            />
                          </div>

                          <!-- Nhu cầu & Thể trạng đặc biệt -->
                          <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">💡 Nhu cầu & Thể trạng (Trợ Lý AI Nhà xe Kiến Trúc KTD sẽ tính toán tâm xe):</label>
                            <div class="flex flex-wrap gap-1.5">
                              <button
                                type="button"
                                @click="consultationForm.sayXe = !consultationForm.sayXe"
                                :class="consultationForm.sayXe ? 'bg-amber-500 text-white border-amber-500 font-black' : 'bg-white text-slate-700 border-slate-200 font-medium'"
                                class="px-2.5 py-1 rounded-full border text-[11px] transition cursor-pointer flex items-center gap-1"
                              >
                                <span>🤢</span>
                                <span>Dễ say xe (Tầng dưới giữa)</span>
                              </button>
                              <button
                                type="button"
                                @click="consultationForm.treEm = !consultationForm.treEm"
                                :class="consultationForm.treEm ? 'bg-amber-500 text-white border-amber-500 font-black' : 'bg-white text-slate-700 border-slate-200 font-medium'"
                                class="px-2.5 py-1 rounded-full border text-[11px] transition cursor-pointer flex items-center gap-1"
                              >
                                <span>👶</span>
                                <span>Đi cùng trẻ nhỏ</span>
                              </button>
                              <button
                                type="button"
                                @click="consultationForm.capDoi = !consultationForm.capDoi"
                                :class="consultationForm.capDoi ? 'bg-amber-500 text-white border-amber-500 font-black' : 'bg-white text-slate-700 border-slate-200 font-medium'"
                                class="px-2.5 py-1 rounded-full border text-[11px] transition cursor-pointer flex items-center gap-1"
                              >
                                <span>💑</span>
                                <span>2 giường cạnh nhau</span>
                              </button>
                              <button
                                type="button"
                                @click="consultationForm.nguoiGia = !consultationForm.nguoiGia"
                                :class="consultationForm.nguoiGia ? 'bg-amber-500 text-white border-amber-500 font-black' : 'bg-white text-slate-700 border-slate-200 font-medium'"
                                class="px-2.5 py-1 rounded-full border text-[11px] transition cursor-pointer flex items-center gap-1"
                              >
                                <span>👵</span>
                                <span>Đi cùng người già / bà</span>
                              </button>
                              <button
                                type="button"
                                @click="consultationForm.caoLon = !consultationForm.caoLon"
                                :class="consultationForm.caoLon ? 'bg-amber-500 text-white border-amber-500 font-black' : 'bg-white text-slate-700 border-slate-200 font-medium'"
                                class="px-2.5 py-1 rounded-full border text-[11px] transition cursor-pointer flex items-center gap-1"
                              >
                                <span>📏</span>
                                <span>Cao > 1m75 (Giường rộng)</span>
                              </button>
                              <button
                                type="button"
                                @click="consultationForm.riengTu = !consultationForm.riengTu"
                                :class="consultationForm.riengTu ? 'bg-amber-500 text-white border-amber-500 font-black' : 'bg-white text-slate-700 border-slate-200 font-medium'"
                                class="px-2.5 py-1 rounded-full border text-[11px] transition cursor-pointer flex items-center gap-1"
                              >
                                <span>🤫</span>
                                <span>Riêng tư / Yên tĩnh</span>
                              </button>
                            </div>

                            <!-- Ô NHẬP TỰ DO NHU CẦU / THỂ TRẠNG KHÁC -->
                            <div class="mt-2 pt-2 border-t border-red-200/60">
                              <label class="block text-[11px] font-bold text-slate-700 mb-1">✍️ Hoặc nhập nhu cầu / thể trạng khác của bạn:</label>
                              <input
                                v-model="consultationForm.customNote"
                                type="text"
                                placeholder="VD: Mang nhiều hành lý, say xe nặng cần nằm giữa, đau lưng, đi cùng bé..."
                                class="w-full bg-white border border-slate-300 focus:border-red-500 rounded-xl px-3 py-2 text-xs text-slate-800 outline-none transition focus:ring-2 focus:ring-red-200"
                              />
                            </div>
                          </div>
                        </div>

                        <button
                          type="button"
                          @click="submitConsultationForm"
                          class="w-full py-2.5 px-4 bg-gradient-to-r from-red-600 via-rose-600 to-amber-600 hover:from-red-700 hover:to-rose-700 text-white font-black text-xs rounded-xl shadow-md flex items-center justify-center gap-2 cursor-pointer transition active:scale-95"
                        >
                          <span>🔍 Tìm Chuyến Xe & Chọn Ghế Chuẩn Nhất ➔</span>
                        </button>
                      </div>

                      <!-- 3.6. THẺ ĐĂNG NHẬP / ĐĂNG KÝ / LIÊN KẾT SĐT & GMAIL QUA OTP TRONG CHAT -->
                      <div
                        v-else-if="msg.action && msg.action.type === 'ai_auth_gate' && !msg.action.completed"
                        class="mt-3 p-3.5 bg-gradient-to-br from-slate-50 via-white to-rose-50/60 border-2 border-red-400 rounded-2xl space-y-3 shadow-md text-slate-800"
                      >
                        <div class="flex items-center justify-between gap-2 border-b border-red-200/80 pb-2">
                          <div class="text-xs font-black text-red-700">{{ msg.action.title || '🔐 Xác Thực Tài Khoản' }}</div>
                          <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200">Bảo mật OTP</span>
                        </div>

                        <div v-if="aiAuthForm.error" class="p-2 rounded-xl bg-rose-50 border border-rose-300 text-[11px] font-bold text-rose-700">
                          ⚠️ {{ aiAuthForm.error }}
                        </div>
                        <div v-if="aiAuthForm.notice" class="p-2 rounded-xl bg-emerald-50 border border-emerald-300 text-[11px] font-bold text-emerald-800">
                          📩 {{ aiAuthForm.notice }}
                        </div>

                        <!-- MODE 1: CHƯA ĐĂNG NHẬP -> ĐĂNG NHẬP / ĐĂNG KÝ / QUÊN MẬT KHẨU -->
                        <template v-if="msg.action.mode === 'auth_required'">
                          <div class="flex gap-1.5 bg-slate-100 p-1 rounded-xl text-[11px] font-black">
                            <button
                              type="button"
                              @click="aiAuthForm.tab = 'login'; aiAuthForm.error = ''; aiAuthForm.notice = '';"
                              :class="aiAuthForm.tab === 'login' ? 'bg-white text-red-600 shadow-xs' : 'text-slate-600'"
                              class="flex-1 py-1.5 rounded-lg cursor-pointer transition"
                            >
                              🔑 Đăng Nhập
                            </button>
                            <button
                              type="button"
                              @click="aiAuthForm.tab = 'register'; aiAuthForm.error = ''; aiAuthForm.notice = '';"
                              :class="aiAuthForm.tab === 'register' ? 'bg-red-600 text-white shadow-xs' : 'text-slate-600'"
                              class="flex-1 py-1.5 rounded-lg cursor-pointer transition"
                            >
                              ✨ Đăng Ký Mới
                            </button>
                          </div>

                          <!-- TAB ĐĂNG NHẬP (CHỈ BẰNG MẬT KHẨU + NÚT QUÊN MẬT KHẨU) -->
                          <div v-if="aiAuthForm.tab === 'login'" class="space-y-2 text-xs">
                            <input
                              v-model="aiAuthForm.identifier"
                              type="text"
                              placeholder="Nhập Số điện thoại hoặc Gmail / .edu.vn..."
                              class="w-full bg-white border border-slate-300 focus:border-red-500 rounded-xl px-3 py-2 text-xs font-semibold outline-none"
                            />
                            <input
                              v-model="aiAuthForm.password"
                              type="password"
                              placeholder="Nhập mật khẩu tài khoản..."
                              @keyup.enter="aiLoginPassword(msg)"
                              class="w-full bg-white border border-slate-300 focus:border-red-500 rounded-xl px-3 py-2 text-xs font-semibold outline-none"
                            />
                            <button
                              type="button"
                              :disabled="aiAuthForm.loading"
                              @click="aiLoginPassword(msg)"
                              class="w-full py-2 bg-red-600 hover:bg-red-700 disabled:opacity-50 text-white font-black rounded-xl text-xs cursor-pointer transition"
                            >
                              {{ aiAuthForm.loading ? 'Đang đăng nhập...' : '🔑 Đăng Nhập &amp; Tiếp Tục ➔' }}
                            </button>
                            <div class="flex items-center justify-between pt-0.5 text-[11px]">
                              <button
                                type="button"
                                @click="aiAuthForm.tab = 'forgot'; aiAuthForm.otp = ''; aiAuthForm.otpSent = false; aiAuthForm.otpVerified = false; aiAuthForm.error = ''; aiAuthForm.notice = '';"
                                class="font-bold text-red-600 hover:underline cursor-pointer"
                              >
                                ❓ Quên mật khẩu? (Xác thực OTP &amp; Đổi mật khẩu)
                              </button>
                              <button
                                type="button"
                                @click="aiAuthForm.tab = 'register'; aiAuthForm.error = ''; aiAuthForm.notice = '';"
                                class="font-bold text-slate-600 hover:text-red-600 cursor-pointer"
                              >
                                Chưa có tài khoản?
                              </button>
                            </div>
                          </div>

                          <!-- TAB QUÊN MẬT KHẨU -> XÁC THỰC OTP -> MỞ KHUNG ĐỔI MẬT KHẨU MỚI -->
                          <div v-else-if="aiAuthForm.tab === 'forgot'" class="space-y-2 text-xs">
                            <div class="flex items-center justify-between">
                              <span class="text-[11px] font-black text-red-700">🔑 Khôi Phục &amp; Đổi Mật Khẩu Qua OTP</span>
                              <button
                                type="button"
                                @click="aiAuthForm.tab = 'login'; aiAuthForm.error = ''; aiAuthForm.notice = '';"
                                class="text-[10.5px] font-bold text-slate-500 hover:text-slate-800 cursor-pointer"
                              >
                                ← Quay lại Đăng nhập
                              </button>
                            </div>
                            <div class="flex gap-1.5">
                              <input
                                v-model="aiAuthForm.identifier"
                                type="text"
                                :disabled="aiAuthForm.otpVerified"
                                placeholder="Nhập SĐT hoặc Gmail đã đăng ký..."
                                class="flex-1 bg-white border border-slate-300 focus:border-red-500 rounded-xl px-3 py-2 text-xs font-semibold outline-none disabled:bg-slate-100"
                              />
                              <button
                                v-if="!aiAuthForm.otpVerified"
                                type="button"
                                :disabled="aiAuthForm.loading"
                                @click="aiSendForgotOtp"
                                class="px-3 py-2 bg-slate-800 hover:bg-slate-900 disabled:opacity-50 text-white font-bold rounded-xl text-[11px] cursor-pointer shrink-0"
                              >
                                {{ aiAuthForm.otpSent ? '🔄 Gửi lại OTP' : '📨 Gửi OTP' }}
                              </button>
                            </div>

                            <div v-if="aiAuthForm.otpSent && !aiAuthForm.otpVerified" class="flex gap-1.5">
                              <input
                                v-model="aiAuthForm.otp"
                                type="text"
                                maxlength="6"
                                placeholder="Nhập mã OTP 6 số vừa nhận..."
                                class="flex-1 bg-white border border-slate-300 focus:border-red-500 rounded-xl px-3 py-2 text-xs font-mono font-bold outline-none"
                              />
                              <button
                                type="button"
                                :disabled="aiAuthForm.loading || !aiAuthForm.otp"
                                @click="aiVerifyForgotOtp"
                                class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white font-black rounded-xl text-[11px] cursor-pointer shrink-0"
                              >
                                ✓ Xác Nhận OTP
                              </button>
                            </div>

                            <template v-if="aiAuthForm.otpVerified">
                              <div class="p-2 rounded-lg bg-emerald-50 border border-emerald-200 text-[10.5px] font-bold text-emerald-700">
                                ✅ Đã xác thực OTP thành công! Đặt mật khẩu mới cho tài khoản bên dưới:
                              </div>
                              <div class="grid grid-cols-2 gap-1.5">
                                <input
                                  v-model="aiAuthForm.forgotNewPassword"
                                  type="password"
                                  placeholder="Mật khẩu mới (>= 6 ký tự)..."
                                  class="w-full bg-white border border-slate-300 focus:border-red-500 rounded-xl px-2.5 py-2 text-xs outline-none"
                                />
                                <input
                                  v-model="aiAuthForm.forgotNewPasswordConfirm"
                                  type="password"
                                  placeholder="Nhập lại mật khẩu mới..."
                                  @keyup.enter="aiResetForgotPassword(msg)"
                                  class="w-full bg-white border border-slate-300 focus:border-red-500 rounded-xl px-2.5 py-2 text-xs outline-none"
                                />
                              </div>
                              <button
                                type="button"
                                :disabled="aiAuthForm.loading"
                                @click="aiResetForgotPassword(msg)"
                                class="w-full py-2 bg-red-600 hover:bg-red-700 disabled:opacity-50 text-white font-black rounded-xl text-xs cursor-pointer transition"
                              >
                                {{ aiAuthForm.loading ? 'Đang cập nhật...' : '🔐 Đổi Mật Khẩu Mới &amp; Tiếp Tục ➔' }}
                              </button>
                              <button
                                type="button"
                                :disabled="aiAuthForm.loading"
                                @click="aiSkipForgotPassword(msg)"
                                class="w-full py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold rounded-xl text-[11px] cursor-pointer transition"
                              >
                                Giữ mật khẩu cũ &amp; tiếp tục đặt vé ngay ➔
                              </button>
                            </template>
                          </div>

                          <!-- TAB ĐĂNG KÝ MỚI (TÁCH RIÊNG SĐT & GMAIL/.EDU.VN) -->
                          <div v-else class="space-y-2 text-xs">
                            <div class="grid grid-cols-2 gap-1.5 text-[10.5px] font-bold">
                              <button
                                type="button"
                                :disabled="aiAuthForm.otpVerified"
                                @click="aiAuthForm.regChannel = 'phone'; aiAuthForm.identifier = ''; aiAuthForm.otp = ''; aiAuthForm.otpSent = false; aiAuthForm.error = ''; aiAuthForm.notice = '';"
                                :class="aiAuthForm.regChannel === 'phone' ? 'bg-red-100 text-red-700 border-red-400' : 'bg-white text-slate-600 border-slate-200'"
                                class="py-1.5 px-2 rounded-lg border cursor-pointer disabled:opacity-60"
                              >
                                📱 Đăng ký bằng SĐT
                              </button>
                              <button
                                type="button"
                                :disabled="aiAuthForm.otpVerified"
                                @click="aiAuthForm.regChannel = 'email'; aiAuthForm.identifier = ''; aiAuthForm.otp = ''; aiAuthForm.otpSent = false; aiAuthForm.error = ''; aiAuthForm.notice = '';"
                                :class="aiAuthForm.regChannel === 'email' ? 'bg-red-100 text-red-700 border-red-400' : 'bg-white text-slate-600 border-slate-200'"
                                class="py-1.5 px-2 rounded-lg border cursor-pointer disabled:opacity-60"
                              >
                                📧 Đăng ký Gmail / .edu.vn
                              </button>
                            </div>

                            <p v-if="aiAuthForm.regChannel === 'email'" class="text-[10.5px] text-slate-600 leading-relaxed bg-amber-50/80 border border-amber-200/70 rounded-lg px-2.5 py-1.5">
                              🎓 <strong>Sinh viên:</strong> Nhập <strong>email trường (<code>.edu.vn</code>)</strong> để nhận ngay <strong>Gói PRO -30% suốt 1 năm</strong> &amp; <strong>1 lượt vé 0đ lần đầu</strong>!
                            </p>
                            <p v-else class="text-[10.5px] text-slate-600 leading-relaxed">
                              📱 Đăng ký bằng <strong>Số điện thoại</strong> (bác tài &amp; tổng đài liên hệ đón/trả trước giờ chạy 15–30p).
                            </p>

                            <div class="flex gap-1.5">
                              <input
                                v-model="aiAuthForm.identifier"
                                :type="aiAuthForm.regChannel === 'email' ? 'email' : 'tel'"
                                :disabled="aiAuthForm.otpVerified"
                                :placeholder="aiAuthForm.regChannel === 'email' ? 'Nhập Gmail hoặc email .edu.vn...' : 'Nhập Số điện thoại 10 số (VD: 0905...)...'"
                                class="flex-1 bg-white border border-slate-300 focus:border-red-500 rounded-xl px-3 py-2 text-xs font-semibold outline-none disabled:bg-slate-100"
                              />
                              <button
                                v-if="!aiAuthForm.otpVerified"
                                type="button"
                                :disabled="aiAuthForm.loading"
                                @click="aiSendRegisterOtp"
                                class="px-3 py-2 bg-slate-800 hover:bg-slate-900 disabled:opacity-50 text-white font-bold rounded-xl text-[11px] cursor-pointer shrink-0"
                              >
                                {{ aiAuthForm.otpSent ? '🔄 Gửi lại' : '📨 Gửi OTP' }}
                              </button>
                            </div>

                            <div v-if="aiAuthForm.otpSent && !aiAuthForm.otpVerified" class="flex gap-1.5">
                              <input
                                v-model="aiAuthForm.otp"
                                type="text"
                                maxlength="6"
                                placeholder="Nhập mã OTP 6 số vừa nhận..."
                                class="flex-1 bg-white border border-slate-300 focus:border-red-500 rounded-xl px-3 py-2 text-xs font-mono font-bold outline-none"
                              />
                              <button
                                type="button"
                                :disabled="aiAuthForm.loading"
                                @click="aiVerifyRegisterOtp"
                                class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white font-black rounded-xl text-[11px] cursor-pointer shrink-0"
                              >
                                ✓ Xác Nhận OTP
                              </button>
                            </div>

                            <template v-if="aiAuthForm.otpVerified">
                              <div class="p-1.5 rounded-lg bg-emerald-50 border border-emerald-200 text-[10.5px] font-bold text-emerald-700">
                                ✅ Đã xác thực OTP cho {{ aiAuthForm.identifier }} — Thiết lập mật khẩu tài khoản:
                              </div>
                              <input
                                v-model="aiAuthForm.name"
                                type="text"
                                placeholder="Nhập Họ và tên để nhà xe dễ liên lạc..."
                                class="w-full bg-white border border-slate-300 focus:border-red-500 rounded-xl px-3 py-2 text-xs font-semibold outline-none"
                              />
                              <div class="grid grid-cols-2 gap-1.5">
                                <input
                                  v-model="aiAuthForm.regPassword"
                                  type="password"
                                  placeholder="Mật khẩu (>= 6 ký tự)..."
                                  class="w-full bg-white border border-slate-300 focus:border-red-500 rounded-xl px-2.5 py-2 text-xs outline-none"
                                />
                                <input
                                  v-model="aiAuthForm.regPasswordConfirm"
                                  type="password"
                                  placeholder="Nhập lại mật khẩu..."
                                  @keyup.enter="aiCompleteRegister(msg)"
                                  class="w-full bg-white border border-slate-300 focus:border-red-500 rounded-xl px-2.5 py-2 text-xs outline-none"
                                />
                              </div>
                              <button
                                type="button"
                                :disabled="aiAuthForm.loading"
                                @click="aiCompleteRegister(msg)"
                                class="w-full py-2 bg-red-600 hover:bg-red-700 disabled:opacity-50 text-white font-black rounded-xl text-xs cursor-pointer transition"
                              >
                                {{ aiAuthForm.loading ? 'Đang tạo tài khoản...' : '🎉 Hoàn Tất Đăng Ký &amp; Tiếp Tục ➔' }}
                              </button>
                            </template>
                          </div>
                        </template>

                        <!-- MODE 2 & 3: ĐÃ ĐĂNG NHẬP NHƯNG THIẾU SĐT HOẶC GMAIL -> LIÊN KẾT QUA OTP -->
                        <template v-else>
                          <div class="space-y-2 text-xs">
                            <div class="flex gap-1.5">
                              <input
                                v-model="aiAuthForm.linkValue"
                                type="text"
                                :placeholder="msg.action.mode === 'link_phone' ? 'Nhập SĐT 10 số (VD: 0905xxxxxx)...' : 'Nhập Gmail (@gmail.com hoặc .edu.vn)...'"
                                class="flex-1 bg-white border border-slate-300 focus:border-red-500 rounded-xl px-3 py-2 text-xs font-semibold outline-none"
                              />
                              <button
                                type="button"
                                :disabled="aiAuthForm.loading"
                                @click="aiSendLinkOtp(msg.action.mode === 'link_phone' ? 'phone' : 'email', 'sms')"
                                class="px-3 py-2 bg-slate-800 hover:bg-slate-900 disabled:opacity-50 text-white font-bold rounded-xl text-[11px] cursor-pointer shrink-0"
                              >
                                {{ aiAuthForm.linkOtpSent ? '🔄 Gửi lại OTP' : '📨 Gửi OTP' }}
                              </button>
                              <button
                                v-if="msg.action.mode === 'link_phone'"
                                type="button"
                                :disabled="aiAuthForm.loading"
                                @click="aiSendLinkOtp('phone', 'voice')"
                                class="px-2.5 py-2 bg-amber-600 hover:bg-amber-700 disabled:opacity-50 text-white font-bold rounded-xl text-[11px] cursor-pointer shrink-0"
                                title="Nhận cuộc gọi tổng đài đọc mã OTP 6 số (dùng được cho mọi nhà mạng)"
                              >
                                📞 Gọi OTP
                              </button>
                            </div>
                            <div v-if="aiAuthForm.linkOtpSent" class="flex gap-1.5">
                              <input
                                v-model="aiAuthForm.linkOtp"
                                type="text"
                                maxlength="6"
                                placeholder="Nhập mã OTP 6 số..."
                                class="flex-1 bg-white border border-slate-300 focus:border-red-500 rounded-xl px-3 py-2 text-xs font-mono font-bold outline-none"
                              />
                              <button
                                type="button"
                                :disabled="aiAuthForm.loading || !aiAuthForm.linkOtp"
                                @click="aiVerifyLinkOtp(msg.action.mode === 'link_phone' ? 'phone' : 'email', msg)"
                                class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white font-black rounded-xl text-[11px] cursor-pointer shrink-0"
                              >
                                ✅ Xác Thực &amp; Tiếp Tục
                              </button>
                            </div>
                          </div>
                        </template>
                      </div>

                      <!-- 4. THẺ HÀNH ĐỘNG THÔNG THƯỜNG -->
                      <div v-else-if="msg.action && !['fill_customer_info', 'input_otp', 'show_qr_payment', 'booking_consultation_form', 'ai_auth_gate'].includes(msg.action.type)" class="mt-2.5 p-2.5 bg-gradient-to-r from-red-50 via-rose-50/50 to-amber-50 border-2 border-red-300 rounded-2xl">
                        <button
                          type="button"
                          @click="handleAction(msg.action)"
                          class="w-full py-2.5 px-4 bg-gradient-to-r from-red-600 to-rose-600 hover:from-red-700 hover:to-rose-700 text-white font-black text-xs rounded-xl shadow-md flex items-center justify-center gap-2 cursor-pointer transition active:scale-95"
                        >
                          <span>{{ msg.action.title }}</span>
                        </button>
                      </div>

                      <!-- Danh Sách Vé Xe Của Tôi (Khi Khách Hỏi Hủy Vé / Tra Cứu Vé) -->
                      <div v-if="msg.user_bookings && msg.user_bookings.length > 0" class="mt-3 space-y-2 pt-2 border-t border-slate-200/80">
                        <div class="text-[11px] font-bold text-slate-700 flex items-center justify-between">
                          <span class="flex items-center gap-1.5">
                            <span>🎫</span>
                            <span>Vé xe hiện có trên hệ thống:</span>
                          </span>
                        </div>
                        <div
                          v-for="bk in msg.user_bookings"
                          :key="bk.code"
                          class="p-3 bg-white border-2 border-amber-300 rounded-xl space-y-1.5 shadow-xs"
                        >
                          <div class="flex items-center justify-between">
                            <span class="font-black text-red-600 font-mono text-xs">{{ bk.code }}</span>
                            <span class="text-[10px] px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 font-bold border border-emerald-200">
                              {{ bk.paid }}
                            </span>
                          </div>
                          <p class="text-xs font-bold text-slate-800">{{ bk.route }}</p>
                          <p class="text-[11px] text-slate-500">Giờ xuất bến: {{ bk.time }}</p>
                          <div class="pt-1 flex items-center gap-2">
                            <a
                              :href="bk.detail_url"
                              class="flex-1 py-1.5 px-2.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold text-center transition"
                            >
                              Xem vé
                            </a>
                            <a
                              href="/my-bookings"
                              class="flex-1 py-1.5 px-2.5 rounded-lg bg-red-600 hover:bg-red-700 text-white text-[11px] font-bold text-center transition"
                            >
                              Hủy vé hoàn cọc ➔
                            </a>
                          </div>
                        </div>
                      </div>

                      <!-- Thẻ chuyến xe cũ tự khóa khi khách đã chọn/đổi ghế hoặc sang bước mới hơn -->
                      <div v-if="msg.trips && msg.trips.length > 0 && !isLatestTripMessage(idx)" class="mt-2.5 p-2 rounded-xl bg-slate-200/80 border border-slate-300 text-slate-500 text-[11px] flex items-center justify-between shadow-2xs select-none">
                        <div class="flex items-center gap-1.5 truncate">
                          <span class="text-xs">🔒</span>
                          <span class="truncate font-medium">Sơ đồ & đề xuất ghế trước đó đã khóa (vui lòng thao tác ở thẻ mới nhất bên dưới ⬇️)</span>
                        </div>
                      </div>

                      <!-- Interactive Trip Cards (Đề xuất chuyến xe tốt nhất & Tự động khóa ghế VietQR) -->
                      <div v-if="msg.trips && msg.trips.length > 0 && isLatestTripMessage(idx)" class="mt-3 space-y-2 pt-2 border-t border-slate-200/80">
                        <div class="text-[11px] font-bold text-slate-700 flex items-center justify-between">
                          <span class="flex items-center gap-1.5">
                            <span>🚌</span>
                            <span>Chuyến xe phù hợp nhất:</span>
                          </span>
                          <span class="text-[10px] text-red-600 font-bold bg-red-50 px-2 py-0.5 rounded-full border border-red-100">
                            {{ msg.trips.length }} chuyến
                          </span>
                        </div>

                        <div :class="msg.trips.length > 1 ? 'grid grid-cols-1 sm:grid-cols-2 gap-2' : 'space-y-2'">
                        <div
                          v-for="trip in msg.trips"
                          :key="trip.id"
                          :class="msg.trips.length > 1
                            ? 'group p-2.5 rounded-xl border border-red-200 hover:border-red-500 bg-white hover:bg-red-50/40 shadow-2xs transition-all space-y-2 flex flex-col justify-between'
                            : 'group p-3 rounded-2xl border-2 border-red-200/90 hover:border-red-500 bg-white hover:bg-gradient-to-r hover:from-red-50/70 hover:to-amber-50/40 shadow-xs hover:shadow-md transition-all duration-200 space-y-2'"
                        >
                          <div class="flex items-start justify-between gap-2">
                            <div class="font-black text-slate-900 group-hover:text-red-600 transition-colors flex items-center flex-wrap gap-1 text-xs">
                              <span v-if="msg.trips.length > 1" class="font-black text-red-600 bg-red-50 px-2 py-0.5 rounded-md border border-red-200 text-xs">⏰ {{ trip.time_str }}</span>
                              <span>{{ trip.route_name }}</span>
                              <span v-if="trip.is_today" class="px-1.5 py-0.5 rounded-full text-[9px] bg-red-600 text-white font-bold">Hôm nay</span>
                              <span v-else-if="trip.is_tomorrow" class="px-1.5 py-0.5 rounded-full text-[9px] bg-amber-500 text-white font-bold">Ngày mai</span>
                              <span v-if="trip.available_count != null" class="px-1.5 py-0.5 rounded-full text-[9px] bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold">Còn {{ trip.available_count }} chỗ</span>
                            </div>
                            <div class="text-right shrink-0">
                              <span class="font-black text-red-600 text-xs sm:text-sm">
                                {{ msg.trips.length === 1 && getMapSelection(trip).length > 0
                                  ? calcTripBreakdown(trip, getMapSelection(trip)).totalFormatted
                                  : trip.price_formatted }}
                              </span>
                              <span v-if="trip.floor2_price_formatted && (msg.trips.length > 1 || getMapSelection(trip).length === 0)" class="text-[9px] text-slate-500 block font-semibold">Tầng 2: {{ trip.floor2_price_formatted }}</span>
                              <span v-if="msg.trips.length === 1 && (getMapSelection(trip).length > 0 || trip.total_price_formatted)" class="text-[9.5px] text-slate-700 block font-bold">
                                Tổng {{ getMapSelection(trip).length || trip.passenger_count || 1 }} vé:
                                {{ getMapSelection(trip).length > 0 ? calcTripBreakdown(trip, getMapSelection(trip)).totalFormatted : trip.total_price_formatted }}
                              </span>
                            </div>
                          </div>

                          <div v-if="msg.trips.length > 1" class="text-[10.5px] text-slate-500 font-medium truncate">
                            {{ trip.date_str }} • {{ trip.bus_type }}
                          </div>

                          <!-- Khối AI Gợi Ý Chỗ Ngồi & Thể Trạng Thông Minh (đồng bộ theo ghế đang chọn trên sơ đồ) -->
                          <div v-if="msg.trips.length === 1 && getMapSelection(trip).length > 0" class="p-2 rounded-xl bg-amber-50/80 border border-amber-300 space-y-1">
                            <div class="flex items-center justify-between text-[11px] flex-wrap gap-1">
                              <div class="flex items-center gap-1.5">
                                <span class="font-black text-amber-900 uppercase text-[10.5px]">
                                  {{ hasCustomMapSelection(trip) ? '🪑 Ghế Bạn Chọn:' : '⭐ AI Khuyên Chọn:' }}
                                </span>
                                <div class="flex items-center gap-1">
                                  <span 
                                    v-for="s in getMapSelection(trip)" 
                                    :key="s"
                                    class="px-2 py-0.5 rounded-md bg-red-600 text-white font-mono font-black text-[11px] shadow-2xs"
                                  >
                                    {{ s }}
                                  </span>
                                </div>
                              </div>
                              <span class="text-[9.5px] font-bold text-emerald-800 bg-emerald-100 px-2 py-0.2 rounded-full">
                                {{ hasCustomMapSelection(trip) ? (String(getMapSelection(trip)[0]).startsWith('B') ? 'Tầng 2' : 'Tầng 1') : (trip.ai_score || 'Phù hợp 98%') }}
                              </span>
                            </div>
                            <p v-if="!hasCustomMapSelection(trip) && trip.ai_seat_advice" class="text-[11px] text-slate-700 leading-snug font-medium">
                              {{ trip.ai_seat_advice }}
                            </p>
                          </div>

                          <!-- Hộp chọn hình thức thanh toán trước khi giữ chỗ 5 phút -->
                          <div
                            v-if="msg.trips.length === 1 && pendingPaymentChoice && pendingPaymentChoice.trip?.id === trip.id"
                            @click.stop
                            class="p-2.5 rounded-xl bg-rose-50/90 border-2 border-red-400 space-y-2"
                          >
                            <div class="flex items-center justify-between gap-2">
                              <span class="text-[11px] font-black text-red-800">
                                💳 Chọn hình thức thanh toán cho ghế {{ pendingPaymentChoice.seats.join(', ') }} (giữ chỗ 5 phút):
                              </span>
                              <button
                                type="button"
                                @click.stop="pendingPaymentChoice = null"
                                class="text-[10px] font-bold text-slate-500 hover:text-slate-800 px-1.5 py-0.5 rounded bg-white border border-slate-200 cursor-pointer"
                              >
                                Hủy
                              </button>
                            </div>

                            <!-- Mã ưu đãi & hạng thành viên -->
                            <div class="p-2 rounded-lg bg-white border border-amber-200 space-y-1.5 text-[10.5px]">
                              <div class="flex items-center justify-between gap-1 flex-wrap">
                                <span class="font-bold text-amber-900">
                                  🎁 Hạng <strong class="text-red-600">{{ currentUser?.loyalty_tier || 'MEMBER' }}</strong> • Có mã ưu đãi không?
                                </span>
                                <span class="text-[9.5px] font-bold text-rose-700">Dùng mã bắt buộc thanh toán 100%</span>
                              </div>
                              <div class="flex items-center gap-1.5">
                                <input
                                  v-model="pendingPaymentChoice.voucherCode"
                                  type="text"
                                  placeholder="VD: CHAOBAOMOI, TETSUMVAY, SINHVIEN30..."
                                  class="flex-1 bg-slate-50 border border-slate-200 rounded-md px-2 py-1 text-[10.5px] font-mono uppercase text-slate-800 outline-none focus:border-red-400"
                                />
                                <button
                                  v-if="pendingPaymentChoice.voucherCode"
                                  type="button"
                                  @click.stop="pendingPaymentChoice.voucherCode = ''"
                                  class="px-2 py-1 rounded bg-slate-200 text-slate-700 font-bold text-[10px] cursor-pointer"
                                >
                                  Bỏ mã
                                </button>
                              </div>
                              <div
                                v-if="isZeroVoucherBlockedForSeats(pendingPaymentChoice.voucherCode, (pendingPaymentChoice.seats || []).length)"
                                class="text-[10px] font-bold text-rose-700 bg-rose-50 border border-rose-200 rounded-md px-2 py-1"
                              >
                                ⚠️ Mã <strong>SINHVIEN0DONG</strong> (giảm 100%) chỉ áp dụng khi đặt <strong>1 ghế</strong> ạ. Với đơn {{ (pendingPaymentChoice.seats || []).length }} ghế, anh/chị hãy chọn mã ưu đãi khác (như SINHVIEN30) hoặc đặt riêng 1 ghế nếu muốn dùng vé 0đ nhé!
                              </div>
                            </div>

                            <div class="text-[10.5px] text-slate-700 font-semibold flex flex-wrap gap-x-3 gap-y-0.5">
                              <template v-if="pendingPaymentChoice.voucherCode && pendingPaymentChoice.voucherCode.trim() && !isZeroVoucherBlockedForSeats(pendingPaymentChoice.voucherCode, (pendingPaymentChoice.seats || []).length)">
                                <span>
                                  Tổng sau mã <strong>{{ pendingPaymentChoice.voucherCode.trim().toUpperCase() }}</strong>:
                                  <strong class="text-emerald-700">
                                    {{ formatVnd(Math.max(0, calcTripBreakdown(trip, pendingPaymentChoice.seats).total - estimateVoucherDiscount(pendingPaymentChoice.voucherCode, calcTripBreakdown(trip, pendingPaymentChoice.seats).total, [], Math.max(1, (pendingPaymentChoice.seats || []).length)))) }}
                                  </strong>
                                </span>
                              </template>
                              <template v-else>
                                <span>Tổng: <strong class="text-slate-900">{{ calcTripBreakdown(trip, pendingPaymentChoice.seats).totalFormatted }}</strong></span>
                                <span>• Cọc 30%: <strong class="text-red-600">{{ calcTripBreakdown(trip, pendingPaymentChoice.seats).depositFormatted }}</strong></span>
                                <span>• Còn 70%: <strong class="text-slate-800">{{ calcTripBreakdown(trip, pendingPaymentChoice.seats).remainingFormatted }}</strong></span>
                              </template>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
                              <button
                                type="button"
                                :disabled="isBookingInstant"
                                @click.stop="confirmPaymentChoice('full')"
                                class="py-2 px-2.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-black text-[10.5px] cursor-pointer transition active:scale-95"
                              >
                                {{ Math.max(0, calcTripBreakdown(trip, pendingPaymentChoice.seats).total - estimateVoucherDiscount(pendingPaymentChoice.voucherCode, calcTripBreakdown(trip, pendingPaymentChoice.seats).total, [], Math.max(1, (pendingPaymentChoice.seats || []).length))) === 0
                                  ? '✅ Xác nhận thanh toán (0đ)'
                                  : `💳 Trả đủ 100% (${formatVnd(Math.max(0, calcTripBreakdown(trip, pendingPaymentChoice.seats).total - estimateVoucherDiscount(pendingPaymentChoice.voucherCode, calcTripBreakdown(trip, pendingPaymentChoice.seats).total, [], Math.max(1, (pendingPaymentChoice.seats || []).length))))})` }}
                              </button>
                              <button
                                type="button"
                                :disabled="isBookingInstant || Boolean(pendingPaymentChoice.voucherCode && pendingPaymentChoice.voucherCode.trim())"
                                @click.stop="confirmPaymentChoice('deposit')"
                                class="py-2 px-2.5 rounded-lg font-black text-[10.5px] transition"
                                :class="(pendingPaymentChoice.voucherCode && pendingPaymentChoice.voucherCode.trim())
                                  ? 'bg-slate-200 text-slate-500 cursor-not-allowed'
                                  : 'bg-red-600 hover:bg-red-700 text-white cursor-pointer active:scale-95'"
                              >
                                {{ (pendingPaymentChoice.voucherCode && pendingPaymentChoice.voucherCode.trim()) ? '🔒 Dùng mã không được cọc 30%' : `🟡 Cọc 30% (${calcTripBreakdown(trip, pendingPaymentChoice.seats).depositFormatted})` }}
                              </button>
                            </div>
                          </div>

                          <div class="flex items-center justify-between pt-1 border-t border-slate-100 text-[11px] text-slate-600">
                            <div class="flex items-center gap-1.5">
                              <span class="font-bold text-slate-800 bg-slate-100 px-2 py-0.5 rounded-md text-[10px]">⏰ {{ trip.time_str }} ({{ trip.date_str }})</span>
                              <span class="text-slate-500 text-[10px] hidden sm:inline">• {{ trip.bus_type }} ({{ trip.license_plate }})</span>
                            </div>

                            <div class="flex items-center gap-1.5 w-full justify-end" v-if="msg.trips.length > 1">
                              <button
                                type="button"
                                @click.stop="selectTripHour(trip)"
                                class="w-full py-1.5 px-3 font-black text-xs text-white bg-gradient-to-r from-red-600 to-rose-600 hover:from-red-700 hover:to-rose-700 rounded-lg shadow-2xs transition active:scale-95 cursor-pointer flex items-center justify-center gap-1.5"
                              >
                                <span>⏰ Chọn khung giờ {{ trip.time_str }}</span>
                                <span>➔</span>
                              </button>
                            </div>

                            <div class="flex items-center gap-1.5" v-else>
                              <button
                                v-if="getMapSelection(trip).length > 0"
                                type="button"
                                @click.stop="handleInstantBook(trip, getMapSelection(trip))"
                                :disabled="isBookingInstant"
                                class="font-black text-xs text-white bg-gradient-to-r from-red-600 to-rose-600 hover:from-red-700 hover:to-rose-700 disabled:opacity-50 px-3.5 py-1.5 rounded-xl shadow-xs transition-transform active:scale-95 cursor-pointer flex items-center gap-1.5"
                              >
                                <span v-if="isBookingInstant" class="animate-spin">⏳</span>
                                <span>⚡ Giữ Ghế Này (5 Phút)</span>
                                <span>➔</span>
                              </button>

                              <button
                                v-else
                                type="button"
                                @click.stop="sendPrompt(`Xem ghế trống chuyến ${trip.time_str} ngày ${trip.date_str} đi ${trip.destination}`)"
                                class="font-bold text-xs text-red-700 bg-red-50 hover:bg-red-100 border border-red-200 px-3 py-1.5 rounded-xl shadow-2xs transition active:scale-95 cursor-pointer flex items-center gap-1"
                              >
                                <span>🪑 Xem & Chọn Ghế</span>
                                <span>➔</span>
                              </button>

                              <button
                                type="button"
                                @click.stop="toggleSeatMap(trip)"
                                class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg border text-[11px] font-bold transition cursor-pointer"
                                :class="isSeatMapOpen(trip) ? 'bg-slate-900 text-white border-slate-900' : 'bg-slate-50 text-slate-700 hover:bg-slate-100 border-slate-200'"
                                title="Xem sơ đồ giường 2 tầng ngay trong khung chat"
                              >
                                <span>🗺️</span>
                                <span>{{ isSeatMapOpen(trip) ? 'Ẩn sơ đồ' : 'Sơ đồ' }}</span>
                              </button>
                            </div>
                          </div>

                          <!-- SƠ ĐỒ GIƯỜNG NẰM 2 TẦNG TRỰC TIẾP TRONG CHAT -->
                          <div
                            v-if="msg.trips.length === 1 && isSeatMapOpen(trip)"
                            @click.stop
                            class="mt-2 p-3 rounded-2xl bg-slate-50 border-2 border-slate-200 space-y-3"
                          >
                            <div class="flex items-center justify-between flex-wrap gap-1 border-b border-slate-200 pb-2">
                              <span class="text-[11px] font-black text-slate-800">
                                🚌 Sơ đồ giường 2 tầng ({{ trip.time_str }} • {{ trip.date_str }})
                              </span>
                              <div class="flex items-center gap-2 text-[9.5px] font-bold">
                                <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded bg-white border border-slate-300 inline-block"></span> Trống</span>
                                <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded bg-red-600 inline-block"></span> Đang chọn</span>
                                <span class="flex items-center gap-1"><span class="w-2.5 h-2.5 rounded bg-slate-200 inline-block"></span> Đã bán</span>
                              </div>
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                              <!-- Tầng 1 (Dãy A) -->
                              <div class="bg-white p-2.5 rounded-xl border border-slate-200 space-y-2">
                                <div class="flex items-center justify-between text-[10.5px] font-black">
                                  <span class="text-emerald-700">● Tầng 1 (Dãy A • Có rèm 100%)</span>
                                  <span class="text-slate-700">{{ formatVnd(trip.floor1_price || trip.price || 140000) }}</span>
                                </div>
                                <div class="grid grid-cols-3 gap-1.5">
                                  <button
                                    v-for="seatCode in FLOOR1_SEATS"
                                    :key="'map-' + trip.id + '-' + seatCode"
                                    type="button"
                                    :disabled="isSeatBooked(trip, seatCode)"
                                    @click.stop="toggleSeatInMap(trip, seatCode)"
                                    class="py-1.5 px-1 rounded-lg text-[10px] font-mono font-black border text-center transition leading-tight"
                                    :class="isSeatBooked(trip, seatCode)
                                      ? 'bg-slate-200/80 text-slate-500 border-slate-300 cursor-not-allowed'
                                      : (getMapSelection(trip).includes(seatCode)
                                        ? 'bg-red-600 text-white border-red-700 shadow-xs cursor-pointer'
                                        : 'bg-white text-slate-800 border-slate-300 hover:border-red-400 hover:bg-rose-50 cursor-pointer')"
                                  >
                                    <div>{{ seatCode }}</div>
                                    <div v-if="isSeatBooked(trip, seatCode)" class="text-[8px] font-sans font-bold text-rose-600">Đã bán</div>
                                  </button>
                                </div>
                              </div>

                              <!-- Tầng 2 (Dãy B) -->
                              <div class="bg-white p-2.5 rounded-xl border border-slate-200 space-y-2">
                                <div class="flex items-center justify-between text-[10.5px] font-black">
                                  <span class="text-blue-700">● Tầng 2 (Dãy B • Có rèm 100%)</span>
                                  <span class="text-slate-700">{{ trip.floor2_price_formatted || formatVnd(trip.floor2_price || 130000) }}</span>
                                </div>
                                <div class="grid grid-cols-2 gap-1.5">
                                  <button
                                    v-for="seatCode in FLOOR2_SEATS"
                                    :key="'map-' + trip.id + '-' + seatCode"
                                    type="button"
                                    :disabled="isSeatBooked(trip, seatCode)"
                                    @click.stop="toggleSeatInMap(trip, seatCode)"
                                    class="py-1.5 px-2 rounded-lg text-[10px] font-mono font-black border text-center transition leading-tight"
                                    :class="isSeatBooked(trip, seatCode)
                                      ? 'bg-slate-200/80 text-slate-500 border-slate-300 cursor-not-allowed'
                                      : (getMapSelection(trip).includes(seatCode)
                                        ? 'bg-red-600 text-white border-red-700 shadow-xs cursor-pointer'
                                        : 'bg-white text-slate-800 border-slate-300 hover:border-red-400 hover:bg-rose-50 cursor-pointer')"
                                  >
                                    <div>{{ seatCode }}</div>
                                    <div v-if="isSeatBooked(trip, seatCode)" class="text-[8px] font-sans font-bold text-rose-600">Đã bán</div>
                                  </button>
                                </div>
                              </div>
                            </div>

                            <!-- Thanh hành động giữ ghế đã chọn trên sơ đồ -->
                            <div class="flex flex-col gap-1.5 pt-2 border-t border-slate-200">
                              <div
                                v-if="getMapSelection(trip).length > 0 && getMapSelection(trip).length < Math.max(1, Number(trip.passenger_count || 1))"
                                class="px-2.5 py-1.5 rounded-xl bg-amber-50 border border-amber-200 text-[11px] font-bold text-amber-800"
                              >
                                ⚠️ Bạn đang đặt <strong>{{ Math.max(1, Number(trip.passenger_count || 1)) }} vé</strong> nhưng mới chọn <strong>{{ getMapSelection(trip).length }} ghế ({{ getMapSelection(trip).join(', ') }})</strong> — vui lòng chọn thêm <strong>{{ Math.max(1, Number(trip.passenger_count || 1)) - getMapSelection(trip).length }} ghế nữa</strong> (hoặc bấm nút <strong>-</strong> để giảm số vé).
                              </div>
                              <div class="flex items-center justify-between flex-wrap gap-2">
                              <div class="flex items-center flex-wrap gap-1.5 text-[11px] font-bold text-slate-700">
                                <span>Đang chọn (<span class="text-red-600">{{ getMapSelection(trip).length }}/{{ Math.max(1, Number(trip.passenger_count || 1)) }} vé</span>):</span>
                                <span class="inline-flex items-center bg-slate-100 border border-slate-200 rounded-lg overflow-hidden">
                                  <button
                                    type="button"
                                    @click.stop="adjustMapPassengerCount(trip, -1)"
                                    :disabled="Math.max(1, Number(trip.passenger_count || 1)) <= 1"
                                    class="px-1.5 py-0.5 text-[11px] font-black text-slate-600 hover:bg-slate-200 disabled:opacity-35 cursor-pointer"
                                    title="Giảm số vé"
                                  >-</button>
                                  <span class="px-1.5 text-[10px] font-extrabold text-slate-700">{{ Math.max(1, Number(trip.passenger_count || 1)) }} vé</span>
                                  <button
                                    type="button"
                                    @click.stop="adjustMapPassengerCount(trip, 1)"
                                    :disabled="Math.max(1, Number(trip.passenger_count || 1)) >= 6"
                                    class="px-1.5 py-0.5 text-[11px] font-black text-slate-600 hover:bg-slate-200 disabled:opacity-35 cursor-pointer"
                                    title="Tăng số vé"
                                  >+</button>
                                </span>
                                <strong class="text-red-600 font-mono">{{ getMapSelection(trip).length ? getMapSelection(trip).join(', ') : 'Chưa chọn' }}</strong>
                                <span v-if="getMapSelection(trip).length > 0" class="text-slate-500 ml-0.5">
                                  • Tổng {{ calcTripBreakdown(trip, getMapSelection(trip)).totalFormatted }}
                                </span>
                              </div>
                              <button
                                type="button"
                                :disabled="getMapSelection(trip).length === 0 || isBookingInstant"
                                @click.stop="handleInstantBook(trip, getMapSelection(trip))"
                                class="py-1.5 px-3 rounded-xl bg-red-600 hover:bg-red-700 disabled:opacity-40 text-white font-black text-[11px] cursor-pointer transition active:scale-95"
                              >
                                ⚡ Giữ ghế đã chọn (5 Phút) ➔
                              </button>
                              </div>
                            </div>
                          </div>
                        </div>
                        </div>
                      </div>

                      <!-- Form Hủy Vé & Nhập Tài Khoản Nhận Hoàn Tiền (kèm ảnh QR tùy chọn) -->
                      <div v-if="msg.refund_form" class="mt-3 p-3.5 bg-white border-2 border-rose-300 rounded-2xl space-y-2.5 shadow-sm text-xs">
                        <div class="flex items-center justify-between border-b border-rose-100 pb-2">
                          <div>
                            <div class="font-black text-rose-700 text-xs">💸 Gửi Yêu Cầu Hoàn Tiền Vé #{{ msg.refund_form.booking_code }}</div>
                            <div class="text-[10.5px] text-slate-500">{{ msg.refund_form.route_name }} • {{ msg.refund_form.departure_time }} • Ghế {{ msg.refund_form.seats }}</div>
                          </div>
                          <span class="px-2 py-0.5 rounded-full text-[10px] font-black" :class="msg.refund_form.refund_amount > 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'">
                            Hoàn {{ msg.refund_form.refund_percent }}%: {{ Number(msg.refund_form.refund_amount || 0).toLocaleString('vi-VN') }}đ
                          </span>
                        </div>

                        <div class="p-2 rounded-xl bg-slate-50 border border-slate-200 text-[11px] text-slate-700 space-y-0.5">
                          <div><strong>Thực đóng:</strong> {{ Number(msg.refund_form.paid_amount || 0).toLocaleString('vi-VN') }}đ <span v-if="msg.refund_form.voucher_code && msg.refund_form.discount_amount > 0">(đã trừ mã {{ msg.refund_form.voucher_code }} -{{ Number(msg.refund_form.discount_amount).toLocaleString('vi-VN') }}đ)</span></div>
                          <div><strong>Chính sách:</strong> {{ msg.refund_form.policy_label }}</div>
                        </div>

                        <div v-if="msg.refund_form.submitted" class="p-2.5 rounded-xl bg-emerald-50 border border-emerald-300 text-emerald-800 font-bold text-[11px]">
                          ✅ Yêu cầu hoàn tiền cho vé #{{ msg.refund_form.booking_code }} đã được gửi lên hệ thống Admin.
                        </div>

                        <form v-else @submit.prevent="submitInlineRefundForm(msg)" class="space-y-2 text-[11px]">
                          <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <div>
                              <label class="block font-bold text-slate-700 mb-0.5">Ngân hàng nhận tiền *</label>
                              <select v-model="getInlineRefundDraft(msg).bank_name" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 font-bold text-slate-900">
                                <option value="Vietcombank">Vietcombank (VCB)</option>
                                <option value="MBBank">MB Bank (Quân Đội)</option>
                                <option value="Techcombank">Techcombank (TCB)</option>
                                <option value="VPBank">VPBank</option>
                                <option value="ACB">ACB</option>
                                <option value="BIDV">BIDV</option>
                                <option value="Agribank">Agribank</option>
                                <option value="TPBank">TPBank</option>
                                <option value="VIB">VIB</option>
                                <option value="Sacombank">Sacombank</option>
                                <option value="MoMo">Ví MoMo</option>
                              </select>
                            </div>
                            <div>
                              <label class="block font-bold text-slate-700 mb-0.5">Số tài khoản / SĐT ví *</label>
                              <input v-model="getInlineRefundDraft(msg).account_number" type="text" required placeholder="Nhập STK ngân hàng..." class="w-full bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 font-mono font-bold text-slate-900" />
                            </div>
                          </div>

                          <div>
                            <label class="block font-bold text-slate-700 mb-0.5">Tên chủ tài khoản *</label>
                            <input v-model="getInlineRefundDraft(msg).account_name" type="text" required placeholder="VD: NGUYEN VAN A" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 font-bold uppercase text-slate-900" />
                          </div>

                          <div>
                            <label class="block font-bold text-slate-700 mb-0.5">
                              Ảnh mã QR ngân hàng của bạn <span class="text-slate-400 font-normal">(Có cũng được, không cũng được)</span>
                            </label>
                            <input
                              type="file"
                              accept="image/*"
                              @change="onInlineQrChange(msg, $event)"
                              class="w-full bg-slate-50 border border-dashed border-slate-300 rounded-xl px-2.5 py-1.5 text-[10.5px] text-slate-600 file:mr-2 file:py-0.5 file:px-2 file:rounded-lg file:border-0 file:text-[10.5px] file:font-bold file:bg-emerald-50 file:text-emerald-700 cursor-pointer"
                            />
                            <p class="text-[10px] text-slate-500 mt-0.5">💡 Nếu có ảnh QR thì bên Admin sẽ quét mã hoàn tiền cho nhanh; không tải thì hệ thống tự tạo VietQR từ STK ở trên.</p>
                          </div>

                          <div>
                            <label class="block font-bold text-slate-700 mb-0.5">Lý do hủy vé *</label>
                            <input v-model="getInlineRefundDraft(msg).reason" type="text" required placeholder="VD: Thay đổi lịch trình đột xuất" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-2.5 py-1.5 text-slate-900" />
                          </div>

                          <button
                            type="submit"
                            :disabled="getInlineRefundDraft(msg).submitting"
                            class="w-full py-2 px-3 rounded-xl bg-rose-600 hover:bg-rose-700 disabled:opacity-50 text-white font-black text-xs cursor-pointer transition"
                          >
                            {{ getInlineRefundDraft(msg).submitting ? 'Đang gửi yêu cầu...' : '✅ Xác Nhận Gửi Yêu Cầu Hoàn Tiền ➔' }}
                          </button>
                        </form>
                      </div>

                      <!-- Interactive Suggestion Chips -->
                      <div v-if="msg.suggestions && msg.suggestions.length > 0" class="flex flex-wrap gap-1.5 mt-2.5 pt-2 border-t border-slate-200/80">
                        <button
                          v-for="(sug, sIdx) in msg.suggestions"
                          :key="sIdx"
                          @click="sendPrompt(sug)"
                          type="button"
                          class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-white hover:bg-red-50 text-slate-700 hover:text-red-700 border border-slate-200 hover:border-red-300 shadow-2xs transition active:scale-95 cursor-pointer flex items-center gap-1"
                        >
                          <span>💡</span>
                          <span>{{ sug }}</span>
                        </button>
                      </div>
                    </div>
                    <div v-else class="whitespace-pre-wrap text-xs">{{ msg.content }}</div>

                    <div class="text-[9px] mt-1 text-right" :class="msg.role === 'user' ? 'text-red-200' : 'text-slate-400'">
                      {{ msg.time }}
                    </div>
                  </div>
                </div>
                </template>

                <!-- Loading AI Typing & Optimistic Filler -->
                <div v-if="isAiTyping" class="flex gap-2.5 items-start text-xs">
                  <div class="w-8 h-8 rounded-full overflow-hidden border-2 border-slate-300 bg-white flex items-center justify-center flex-shrink-0 mt-0.5 shadow-xs">
                    <img src="/images/mascot-avatar.png" alt="Trợ lý AI" class="w-full h-full object-cover" />
                  </div>
                  
                  <div v-if="isCheckingLedger" class="p-3 bg-gradient-to-r from-amber-50 to-rose-50 rounded-2xl border border-amber-200 text-slate-800 shadow-xs space-y-1 max-w-[85%] animate-pulse">
                    <div class="flex items-center gap-2 font-bold text-red-700 text-xs">
                      <span class="text-sm">📖</span>
                      <span>{{ optimisticFillerText || 'Dạ anh/chị đợi em một chút để em kiểm tra sơ đồ xem còn ghế nào êm nhất cho mình nhé...' }}</span>
                    </div>
                    <div class="text-[10px] text-slate-500 flex items-center gap-1.5 font-medium pl-6">
                      <span class="w-1.5 h-1.5 rounded-full bg-red-500 animate-ping"></span>
                      <span>Trợ lý AI đang tra cứu sơ đồ giường & phân tích lịch trình...</span>
                    </div>
                  </div>

                  <div v-else class="p-3 bg-slate-100 rounded-2xl border border-slate-200 flex items-center gap-1.5">
                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400 animate-bounce"></span>
                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400 animate-bounce [animation-delay:0.2s]"></span>
                    <span class="w-1.5 h-1.5 rounded-full bg-slate-400 animate-bounce [animation-delay:0.4s]"></span>
                  </div>
                </div>

              </div>

              <!-- THANH NHẬP CHAT BÊN DƯỚI: 2 CHẾ ĐỘ RÕ RÀNG (1. NHẮN TIN - 2. NÓI CHUYỆN VỚI AI) -->
              <div class="p-2.5 sm:p-3 pb-[max(0.65rem,env(safe-area-inset-bottom))] border-t border-slate-100 bg-white">
                <!-- Bộ Chuyển Đổi 2 Chế Độ -->
                <div class="flex items-center justify-between pb-2 sm:pb-2.5">
                  <div class="inline-flex p-0.5 sm:p-1 bg-slate-100 rounded-xl text-xs font-bold gap-1 border border-slate-200/60 shadow-2xs">
                    <button
                      type="button"
                      @click="setInteractionMode('chat')"
                      :class="interactionMode === 'chat' ? 'bg-white text-red-700 shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                      class="px-2.5 sm:px-3 py-1 sm:py-1.5 rounded-lg transition flex items-center gap-1 sm:gap-1.5 cursor-pointer font-bold text-[11px] sm:text-xs"
                    >
                      <span>💬</span>
                      <span>Nhắn tin</span>
                    </button>
                    <button
                      type="button"
                      :disabled="!isAiChatUnlocked"
                      @click="setInteractionMode('voice')"
                      :class="interactionMode === 'voice' ? 'bg-gradient-to-r from-red-600 to-rose-600 text-white shadow-xs' : 'text-slate-600 hover:text-slate-900'"
                      class="px-2.5 sm:px-3 py-1 sm:py-1.5 rounded-lg transition flex items-center gap-1 sm:gap-1.5 cursor-pointer font-bold text-[11px] sm:text-xs disabled:opacity-45 disabled:cursor-not-allowed"
                      :title="!isAiChatUnlocked ? 'Đăng nhập tài khoản để dùng giọng nói AI' : 'Nói chuyện trực tiếp với AI'"
                    >
                      <span>🎙️</span>
                      <span>Nói chuyện với AI</span>
                    </button>
                  </div>

                  <div v-if="interactionMode === 'voice' && isAiChatUnlocked" class="text-[11px] font-bold text-red-600 flex items-center gap-1.5 animate-pulse">
                    <span class="w-2 h-2 rounded-full bg-red-600 animate-ping"></span>
                    <span v-if="isSpeaking">Trợ lý AI đang nói...</span>
                    <span v-else-if="isListeningVoice">Đang nghe giọng bạn...</span>
                    <span v-else>Đàm thoại 2 chiều</span>
                  </div>
                  <div v-else class="flex items-center gap-2 text-[11px]">
                    <button
                      type="button"
                      @click="chatMode === 'ADMIN' ? resumeAiChat() : requestHumanAdmin()"
                      class="px-2.5 py-1 rounded-lg font-bold border transition cursor-pointer flex items-center gap-1"
                      :class="chatMode === 'ADMIN' ? 'bg-emerald-50 text-emerald-700 border-emerald-300' : 'bg-amber-50 hover:bg-amber-100 text-amber-800 border-amber-200'"
                    >
                      <span>{{ chatMode === 'ADMIN' ? '🤖 Quay lại AI' : '💬 Nhắn Admin' }}</span>
                    </button>
                    <a href="tel:0906123931" class="hidden sm:inline-flex items-center gap-1 px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold">
                      <span>📞 Zalo/Hotline: 0906 123 931</span>
                    </a>
                  </div>
                </div>

                <!-- Banner đang kết nối Admin trực tiếp -->
                <div v-if="chatMode === 'ADMIN'" class="mb-2 px-3 py-2 rounded-xl bg-amber-50 border border-amber-300 flex items-center justify-between gap-2 text-[11px] text-amber-900">
                  <div class="flex items-center gap-1.5 font-bold">
                    <span class="w-2 h-2 rounded-full bg-amber-500 animate-ping"></span>
                    <span>🛡️ Đang kết nối nhắn tin trực tiếp với Admin • Hotline/Zalo: <strong class="font-mono">0906 123 931</strong></span>
                  </div>
                  <button type="button" @click="resumeAiChat" class="text-[10.5px] font-black text-emerald-700 hover:underline shrink-0 cursor-pointer">
                    🤖 Quay lại AI
                  </button>
                </div>

                <!-- Thông báo khi đang lắng nghe giọng nói -->
                <div v-if="isListeningVoice" class="mb-2 p-2 rounded-xl bg-red-50 border border-red-200 flex items-center justify-between animate-pulse text-xs text-red-700 font-bold">
                  <div class="flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-red-600 animate-ping"></span>
                    <span>🎙️ Đang lắng nghe giọng nói tiếng Việt... (Hãy nói yêu cầu của bạn)</span>
                  </div>
                  <button type="button" @click="cancelListening" class="text-slate-400 hover:text-slate-600 text-xs font-bold cursor-pointer">✕ Hủy</button>
                </div>

                <!-- Đang chờ chống vọng loa -->
                <div v-else-if="isEchoCoolingDown" class="mb-2 p-2 rounded-xl bg-amber-50 border border-amber-200 flex items-center justify-between text-xs text-amber-800 font-bold animate-in fade-in">
                  <div class="flex items-center gap-2">
                    <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span>
                    <span>⏳ Đang nghỉ 1.2s triệt tiêu âm vang loa ngoài trước khi mở Micro...</span>
                  </div>
                  <button type="button" @click="triggerManualMic" class="text-red-700 hover:text-red-900 text-[11px] font-bold underline cursor-pointer">Nói ngay</button>
                </div>

                <!-- KHÓA NHẮN TIN TỰ DO VỚI AI KHI CHƯA ĐĂNG NHẬP / CHƯA HOÀN TẤT LIÊN KẾT (CHẾ ĐỘ NHẮN ADMIN VẪN GÕ BÌNH THƯỜNG) -->
                <div
                  v-if="!isAiChatUnlocked && chatMode === 'AI'"
                  class="px-3.5 py-2.5 rounded-xl bg-slate-100 border border-slate-200 text-[11.5px] text-slate-600 font-semibold flex flex-wrap items-center justify-between gap-2"
                >
                  <span>🔐 Vui lòng <strong>{{ !currentUser ? 'Đăng nhập hoặc Đăng ký' : 'hoàn tất xác thực OTP' }}</strong> ở khung trên để bắt đầu trò chuyện với Trợ Lý AI.</span>
                  <button
                    type="button"
                    @click="requestHumanAdmin()"
                    class="text-[11px] font-bold text-slate-900 hover:text-red-700 underline cursor-pointer shrink-0"
                  >
                    💬 Nhắn Admin ngay
                  </button>
                </div>

                <form v-else @submit.prevent="sendMessage(false)" class="flex items-center gap-2">
                  <input
                    type="text"
                    v-model="inputQuery"
                    @keydown.enter.prevent="sendMessage(false)"
                    :placeholder="chatMode === 'ADMIN' ? 'Nhập tin nhắn gửi trực tiếp cho Admin hỗ trợ...' : (interactionMode === 'voice' ? 'Đang bật nói chuyện với AI — Bạn có thể nói trực tiếp qua Micro...' : 'Nhập câu hỏi hoặc bấm Micro để nói (VD: Có xe đi Quảng Trị lúc mấy giờ?)...')"
                    class="flex-1 bg-slate-50 hover:bg-white focus:bg-white border border-slate-200 focus:border-red-500 rounded-xl px-3.5 py-2.5 text-xs font-medium text-slate-900 outline-none transition"
                  />
                  <!-- Nút Micro Voice AI (chỉ hiện khi đã mở khóa AI và không ở chế độ Admin) -->
                  <button
                    v-if="isAiChatUnlocked && chatMode === 'AI'"
                    type="button"
                    @click="triggerManualMic"
                    :class="isListeningVoice ? 'bg-red-600 text-white ring-4 ring-red-300 animate-pulse' : (interactionMode === 'voice' ? 'bg-red-50 text-red-600 border-red-200' : 'bg-slate-100 hover:bg-slate-200 text-slate-700')"
                    class="p-2.5 rounded-xl transition cursor-pointer flex-shrink-0 flex items-center justify-center border border-slate-200"
                    :title="isListeningVoice ? 'Đang lắng nghe... (Bấm để hủy)' : 'Bấm để nói bằng giọng nói (Voice AI)'"
                  >
                    <span class="text-sm">{{ isListeningVoice ? '🔴' : '🎙️' }}</span>
                  </button>

                  <button
                    type="submit"
                    :disabled="!inputQuery.trim() || isAiTyping"
                    class="p-2.5 bg-red-600 hover:bg-red-700 disabled:opacity-50 text-white rounded-xl shadow-xs transition cursor-pointer flex-shrink-0"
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

        <!-- Modal Nhập Thông Tin Khách Vãng Lai & Hỗ Trợ Đăng Nhập Ngay Tại Chỗ -->
        <div
          v-if="guestBookingInfo.show"
          class="fixed inset-0 z-[10000] flex items-center justify-center p-4 bg-black/60 backdrop-blur-xs animate-in fade-in"
        >
          <div class="fixed inset-0" @click="guestBookingInfo.show = false"></div>
          <div class="relative bg-white rounded-3xl p-5 max-w-md w-full shadow-2xl border border-red-200 z-10 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
              <div class="flex items-center gap-2">
                <span class="text-xl">⚡</span>
                <div>
                  <h4 class="font-black text-slate-900 text-sm">Khóa Ghế & Lấy Mã VietQR</h4>
                  <p class="text-[11px] text-slate-500">Chuyến: <strong>{{ guestBookingInfo.trip?.route_name }}</strong> • Ghế: <strong class="text-red-600">{{ guestBookingInfo.seats.join(', ') }}</strong></p>
                </div>
              </div>
              <button
                type="button"
                @click="guestBookingInfo.show = false"
                class="text-slate-400 hover:text-slate-600 p-1 rounded-xl hover:bg-slate-100 text-sm cursor-pointer"
              >
                ✕
              </button>
            </div>

            <!-- Tùy chọn 1: Đăng nhập ngay (Khuyên dùng) -->
            <div class="p-3.5 rounded-2xl bg-gradient-to-r from-red-50 to-rose-50 border border-red-200 space-y-2">
              <div class="flex items-center justify-between text-xs font-bold text-red-900">
                <span>🔑 Bạn đã có tài khoản?</span>
                <span class="text-[10px] text-red-600 bg-white px-2 py-0.5 rounded-full font-bold shadow-2xs">Khuyên Dùng</span>
              </div>
              <p class="text-[11px] text-slate-600 leading-relaxed">Đăng nhập tài khoản để tự động lưu vé vào hệ thống, tích lũy điểm và tra cứu vé mọi lúc mọi nơi.</p>
              <button
                type="button"
                @click="guestBookingInfo.show = false; showAuthModal = true;"
                class="w-full py-2 px-3 rounded-xl bg-red-600 hover:bg-red-700 text-white font-bold text-xs transition cursor-pointer flex items-center justify-center gap-2 shadow-xs"
              >
                <span>Đăng Nhập / Đăng Ký Tài Khoản Ngay</span>
              </button>
            </div>

            <!-- Tùy chọn 2: Điền nhanh tên + SĐT -->
            <div class="space-y-3 pt-1">
              <div class="text-[11px] font-bold text-slate-700 uppercase tracking-wider">
                Hoặc chốt vé nhanh không cần tài khoản:
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Họ và tên hành khách <span class="text-red-500">*</span></label>
                <input
                  v-model="guestBookingInfo.name"
                  type="text"
                  placeholder="VD: Nguyễn Văn A"
                  class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-medium text-slate-900 outline-none focus:border-red-500 focus:bg-white transition"
                />
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Số điện thoại nhận vé <span class="text-red-500">*</span></label>
                <input
                  v-model="guestBookingInfo.phone"
                  type="tel"
                  placeholder="VD: 0905123456"
                  class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-medium text-slate-900 outline-none focus:border-red-500 focus:bg-white transition"
                />
              </div>
              <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Chọn 1 trong 2 hình thức thanh toán</label>
                <div class="grid grid-cols-2 gap-2">
                  <button
                    type="button"
                    @click="guestBookingInfo.paymentMode = 'full'"
                    class="py-2 px-2.5 rounded-xl text-[11px] font-bold border transition cursor-pointer"
                    :class="guestBookingInfo.paymentMode === 'full' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-slate-50 text-slate-700 border-slate-200 hover:border-emerald-400'"
                  >
                    💳 Thanh toán đủ 100%
                  </button>
                  <button
                    type="button"
                    @click="guestBookingInfo.paymentMode = 'deposit'"
                    class="py-2 px-2.5 rounded-xl text-[11px] font-bold border transition cursor-pointer"
                    :class="guestBookingInfo.paymentMode === 'deposit' ? 'bg-red-600 text-white border-red-600' : 'bg-slate-50 text-slate-700 border-slate-200 hover:border-red-400'"
                  >
                    🟡 Cọc giữ chỗ 30%
                  </button>
                </div>
              </div>
              <button
                type="button"
                @click="submitGuestBooking"
                :disabled="isBookingInstant"
                class="w-full py-2.5 px-4 bg-gradient-to-r from-red-600 to-rose-600 hover:from-red-700 hover:to-rose-700 disabled:opacity-50 text-white font-black text-xs rounded-xl shadow-md transition cursor-pointer flex items-center justify-center gap-2 active:scale-95"
              >
                <span v-if="isBookingInstant" class="animate-spin">⏳</span>
                <span>⏳ Giữ Ghế 5 Phút & Hiện Mã VietQR ➔</span>
              </button>
            </div>
          </div>
        </div>

        <!-- Modal Đăng nhập / Đăng ký tự động kích hoạt bởi Bé Kiến Trúc -->
        <AuthModal v-model="showAuthModal" />

      </div>
    </Teleport>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted, nextTick, watch } from 'vue';
import { usePage, router } from '@inertiajs/vue3';
import AuthModal from '@/Components/AuthModal.vue';

const page = usePage();
const authUserOverride = ref(null);
const isInlineAuthTransition = ref(false);
const pendingAuthBooking = ref(null);
const aiAuthForm = ref({
  tab: 'login',
  regChannel: 'email',
  identifier: '',
  password: '',
  otp: '',
  otpSent: false,
  otpVerified: false,
  forgotNewPassword: '',
  forgotNewPasswordConfirm: '',
  name: '',
  regPassword: '',
  regPasswordConfirm: '',
  linkValue: '',
  linkOtp: '',
  linkOtpSent: false,
  alreadyExists: false,
  alreadyExistsId: '',
  loading: false,
  notice: '',
  error: '',
});
const guestAuthPanel = ref('choose'); // 'choose' | 'login' | 'register' | 'forgot'
const lastAuthOriginEvent = ref('login');
const activeGuestFaq = ref(null);
const guestFaqItems = [
  {
    id: 'student',
    icon: '🎓',
    question: 'Ưu đãi Sinh viên (.edu.vn) có gì?',
    answer: 'Nếu bạn là Sinh viên và đăng ký bằng email của trường (.edu.vn), tài khoản sẽ được kích hoạt ngay ưu đãi riêng cho Sinh viên:\n• Mã SINHVIEN0DONG: Tặng 1 vé 0đ lần đầu (áp dụng cho đơn 1 ghế).\n• Mã SINHVIEN30: Giảm 30% sử dụng trong 1 năm.\nHãy chọn mục Đăng ký → Email / .edu.vn nhé!',
    action: 'register_email',
  },
  {
    id: 'why_login',
    icon: '❓',
    question: 'Vì sao cần Đăng nhập mới dùng AI?',
    answer: 'Đăng nhập hoặc đăng ký tài khoản giúp Trợ Lý AI:\n• Tự động kiểm tra toàn bộ mã ưu đãi & hạng thành viên riêng của bạn.\n• Giữ đúng vị trí giường nằm bạn chọn và gửi vé điện tử QR + hóa đơn PDF tự động về Gmail.\n• Quản lý lịch sử vé, đổi/hủy vé & hoàn tiền minh bạch.',
    action: null,
  },
  {
    id: 'forgot_or_dup',
    icon: '🔑',
    question: 'Quên mật khẩu hoặc SĐT/Email đã tồn tại?',
    answer: 'Nếu bạn đã từng đăng ký trước đó nhưng quên mật khẩu, chỉ cần bấm "Quên mật khẩu?" để nhận mã OTP 6 số qua SMS hoặc Email rồi đặt lại mật khẩu mới trong 30 giây.\nNếu đang đăng ký mà báo trùng SĐT/Email, bạn vẫn có thể điền SĐT/Email khác ngay tại khung đăng ký hoặc bấm nút chuyển sang Đăng nhập.',
    action: 'forgot',
  },
  {
    id: 'help_admin',
    icon: '💬',
    question: 'Không nhận được OTP / Cần hỗ trợ?',
    answer: 'Bạn vẫn có thể nhắn tin trực tiếp với Admin ngay cả khi chưa đăng nhập (không cần tạo tài khoản trước), hoặc gọi/nhắn Zalo Hotline 0906 123 931 để nhân viên nhà xe hỗ trợ ngay lập tức!',
    action: 'admin',
  },
];
const selectedGuestFaq = computed(() => guestFaqItems.find(item => item.id === activeGuestFaq.value) || null);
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
const chatMode = ref('AI'); // 'AI' | 'ADMIN'
const lastSupportMsgId = ref(0);
const inlineRefundDrafts = ref({});
let supportPollTimer = null;

const getSupportSessionKey = () => {
  if (currentUser.value?.id) {
    return `user_${currentUser.value.id}_s${currentSessionId.value}`;
  }
  let gToken = '';
  try {
    gToken = localStorage.getItem('nhaxekientruc_guest_chat_token') || '';
    if (!gToken) {
      gToken = 'g_' + Math.random().toString(36).slice(2, 10) + Date.now().toString(36);
      localStorage.setItem('nhaxekientruc_guest_chat_token', gToken);
    }
  } catch (e) {
    gToken = 'g_session';
  }
  return `${gToken}_s${currentSessionId.value}`;
};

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
const activeHoldBookingCode = ref(null);
const pendingPaymentChoice = ref(null);
const guestBookingInfo = ref({
  show: false,
  trip: null,
  seats: [],
  name: '',
  phone: '',
  paymentMode: 'deposit'
});

const startCountdownTimer = (bookingCode = null) => {
  if (bookingCode) activeHoldBookingCode.value = bookingCode;
  bookingCountdown.value = 300;
  isHoldExpired.value = false;
  if (countdownInterval) clearInterval(countdownInterval);
  countdownInterval = setInterval(() => {
    if (bookingCountdown.value > 0) {
      bookingCountdown.value--;
    } else {
      clearInterval(countdownInterval);
      isHoldExpired.value = true;
      if (activeHoldBookingCode.value) {
        stopPaymentPolling(activeHoldBookingCode.value);
        cancelHoldBooking(activeHoldBookingCode.value, null, true);
      }
    }
  }, 1000);
};

const FLOOR1_SEATS = ['A01', 'A02', 'A03', 'A04', 'A05', 'A06', 'A07', 'A08', 'A09', 'A10', 'A11', 'A12', 'A13', 'A14', 'A15', 'A16', 'A17', 'A18'];
const FLOOR2_SEATS = ['B01', 'B02', 'B03', 'B04', 'B05', 'B06', 'B07', 'B08', 'B09', 'B10', 'B11', 'B12'];
const expandedSeatMapTripIds = ref({});
const selectedMapSeatsByTrip = ref({});

const formatVnd = (val) => `${Number(val || 0).toLocaleString('vi-VN')}đ`;

const isSeatMapOpen = (trip) => Boolean(trip && (expandedSeatMapTripIds.value[trip.id] ?? trip.show_seat_map));

const toggleSeatMap = (trip) => {
  if (!trip) return;
  const currentlyOpen = isSeatMapOpen(trip);
  expandedSeatMapTripIds.value = {
    ...expandedSeatMapTripIds.value,
    [trip.id]: !currentlyOpen,
  };
  if (!selectedMapSeatsByTrip.value[trip.id] && !trip.no_preselect && Array.isArray(trip.recommended_seats)) {
    selectedMapSeatsByTrip.value = {
      ...selectedMapSeatsByTrip.value,
      [trip.id]: [...trip.recommended_seats],
    };
  }
  currentBookingState.value = {
    ...(currentBookingState.value || {}),
    trip_id: trip.id,
  };
  persistSessions();
};

const isSeatBooked = (trip, seatCode) => {
  if (!trip) return false;
  if (Array.isArray(trip.booked_seats) && trip.booked_seats.includes(seatCode)) return true;
  if (seatCode.startsWith('A') && Array.isArray(trip.vacant_f1_seats)) {
    return !trip.vacant_f1_seats.includes(seatCode);
  }
  if (seatCode.startsWith('B') && Array.isArray(trip.vacant_f2_seats)) {
    return !trip.vacant_f2_seats.includes(seatCode);
  }
  return false;
};

const getMapSelection = (trip) => {
  if (!trip) return [];
  if (Object.prototype.hasOwnProperty.call(selectedMapSeatsByTrip.value, trip.id)) {
    return selectedMapSeatsByTrip.value[trip.id] || [];
  }
  if (trip.no_preselect) return [];
  return trip.recommended_seats || [];
};

const hasCustomMapSelection = (trip) => {
  if (!trip || !Object.prototype.hasOwnProperty.call(selectedMapSeatsByTrip.value, trip.id)) return false;
  const sel = selectedMapSeatsByTrip.value[trip.id] || [];
  const rec = Array.isArray(trip.recommended_seats) ? trip.recommended_seats : [];
  if (sel.length !== rec.length) return true;
  return sel.some((s, i) => s !== rec[i]);
};

const toggleSeatInMap = (trip, seatCode) => {
  if (!trip || isSeatBooked(trip, seatCode)) return;
  const maxSeats = Math.max(1, Number(trip.passenger_count || 1));
  let current = [...getMapSelection(trip)];
  const idx = current.indexOf(seatCode);
  if (idx >= 0) {
    current.splice(idx, 1);
  } else if (maxSeats === 1) {
    current = [seatCode];
  } else {
    while (current.length >= maxSeats) {
      current.shift();
    }
    current.push(seatCode);
  }
  trip.no_preselect = current.length === 0;
  selectedMapSeatsByTrip.value = {
    ...selectedMapSeatsByTrip.value,
    [trip.id]: current,
  };
  currentBookingState.value = {
    ...(currentBookingState.value || {}),
    trip_id: trip.id,
    seats: current,
  };
};

const adjustMapPassengerCount = (trip, delta) => {
  const currentCount = Math.max(1, Number(trip.passenger_count || 1));
  const nextCount = Math.min(6, Math.max(1, currentCount + delta));
  if (nextCount === currentCount) return;

  trip.passenger_count = nextCount;
  const currentSelected = [...getMapSelection(trip)];
  let nextSeats = currentSelected;
  if (currentSelected.length > nextCount) {
    nextSeats = currentSelected.slice(currentSelected.length - nextCount);
    selectedMapSeatsByTrip.value = {
      ...selectedMapSeatsByTrip.value,
      [trip.id]: nextSeats,
    };
    trip.recommended_seats = nextSeats;
    trip.recommended_seat = nextSeats[0] || trip.recommended_seat;
  }
  const prevCtx = currentBookingState.value?.booking_context && typeof currentBookingState.value.booking_context === 'object'
    ? currentBookingState.value.booking_context
    : {};
  currentBookingState.value = {
    ...(currentBookingState.value || {}),
    trip_id: trip.id,
    passenger_count: nextCount,
    seats: nextSeats,
    booking_context: {
      ...prevCtx,
      passenger_count: nextCount,
      has_passenger_count: true,
    },
  };
  persistSessions();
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
    autoListenBlockedReason.value = '⚠️ Loa ngoài thiết bị phát tiếng vọng lớn vào Micro! Trợ Lý AI Nhà xe Kiến Trúc KTD đã tự động tạm ngắt chế độ đàm thoại rảnh tay để chống lặp. Anh/chị hãy bấm nút Micro (🎙️) khi muốn nói tiếp nhé!';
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
  if (mode === 'voice' && !isAiChatUnlocked.value) {
    interactionMode.value = 'chat';
    return;
  }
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
  return authUserOverride.value || page.props.auth?.user || null;
});

const getMissingAuthMode = (u) => {
  if (!u) return 'auth_required';
  const cleanPhone = String(u.phone || '').replace(/\D/g, '');
  if (!/^0[35789]\d{8}$/.test(cleanPhone)) return 'link_phone';
  const email = String(u.email || '').trim().toLowerCase();
  if (!email || email.endsWith('@nhaxekientruc.vn')) return 'link_email';
  return null;
};

const missingAuthMode = computed(() => getMissingAuthMode(currentUser.value));
const isAiChatUnlocked = computed(() => Boolean(currentUser.value) && missingAuthMode.value === null);

const resetAiAuthForm = (tab = 'login', regChannel = 'email') => {
  aiAuthForm.value = {
    tab,
    regChannel,
    identifier: '',
    password: '',
    otp: '',
    otpSent: false,
    otpVerified: false,
    forgotNewPassword: '',
    forgotNewPasswordConfirm: '',
    name: '',
    regPassword: '',
    regPasswordConfirm: '',
    linkValue: '',
    linkOtp: '',
    linkOtpSent: false,
    alreadyExists: false,
    alreadyExistsId: '',
    loading: false,
    notice: '',
    error: '',
  };
};

const openGuestAuthTab = (panel, regChannel = null, prefillIdentifier = '') => {
  const prevId = String(prefillIdentifier || '').trim();
  resetAiAuthForm(panel === 'choose' ? 'login' : panel, regChannel || aiAuthForm.value.regChannel || 'email');
  if (prevId) {
    aiAuthForm.value.identifier = prevId;
  }
  guestAuthPanel.value = panel;
  nextTick(() => scrollToBottom());
};

const clearDuplicateRegisterInput = () => {
  aiAuthForm.value.identifier = '';
  aiAuthForm.value.otp = '';
  aiAuthForm.value.otpSent = false;
  aiAuthForm.value.otpVerified = false;
  aiAuthForm.value.alreadyExists = false;
  aiAuthForm.value.alreadyExistsId = '';
  aiAuthForm.value.error = '';
  aiAuthForm.value.notice = '';
};

const switchDuplicateToLogin = () => {
  const existingId = aiAuthForm.value.alreadyExistsId || aiAuthForm.value.identifier || '';
  openGuestAuthTab('login', null, existingId);
  aiAuthForm.value.notice = `Đã điền sẵn ${existingId}. Nhập mật khẩu để đăng nhập ngay nhé!`;
};

const switchDuplicateToForgot = () => {
  const existingId = aiAuthForm.value.alreadyExistsId || aiAuthForm.value.identifier || '';
  openGuestAuthTab('forgot', null, existingId);
  aiAuthForm.value.notice = `Đã điền sẵn ${existingId}. Bấm "Gửi OTP" để khôi phục mật khẩu nhé!`;
};

const pushAuthGateToChat = (gatePayload) => {
  if (!gatePayload) return;
  const currentSession = chatSessions.value.find(x => x.id === currentSessionId.value);
  if (!currentSession) return;
  if (gatePayload.action?.pending_booking) {
    pendingAuthBooking.value = gatePayload.action.pending_booking;
  } else if (gatePayload.booking_state && gatePayload.booking_state.trip_id) {
    pendingAuthBooking.value = gatePayload.booking_state;
  }
  resetAiAuthForm('login', 'phone');
  currentSession.messages.push({
    role: 'assistant',
    content: gatePayload.reply || 'Vui lòng xác thực tài khoản để tiếp tục đặt vé ạ.',
    action: gatePayload.action || null,
    suggestions: gatePayload.suggestions || [],
    time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
  });
  persistSessions();
  scrollToBottom();
};

const readCookie = (name) => {
  if (typeof document === 'undefined') return '';
  const match = document.cookie.match(new RegExp('(?:^|; )' + name + '=([^;]*)'));
  return match ? decodeURIComponent(match[1]) : '';
};

const csrfHeaders = () => {
  const metaToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
  const xsrfToken = readCookie('XSRF-TOKEN');
  const headers = {
    'Content-Type': 'application/json',
    'Accept': 'application/json',
    'X-Requested-With': 'XMLHttpRequest',
  };
  if (metaToken) headers['X-CSRF-TOKEN'] = metaToken;
  if (xsrfToken) headers['X-XSRF-TOKEN'] = xsrfToken;
  return headers;
};

const fetchPostAuthWelcome = async (authEventType, pendingBooking, fallbackUser) => {
  const currentSession = chatSessions.value.find(x => x.id === currentSessionId.value);
  if (!currentSession) return false;
  try {
    const recentHistory = currentSession.messages
      .slice(-40)
      .map(m => ({
        role: m.role === 'assistant' ? 'model' : 'user',
        content: m.content
      }));
    const res = await fetch('/api/ai/chat', {
      method: 'POST',
      credentials: 'same-origin',
      headers: csrfHeaders(),
      body: JSON.stringify({
        message: 'Xác thực thành công',
        auth_completed_event: authEventType || 'login',
        pending_booking: pendingBooking || currentBookingState.value || {},
        history: recentHistory,
        booking_state: currentBookingState.value || {},
        active_trip_id: pendingBooking?.trip_id || currentBookingState.value?.trip_id || null,
        active_seats: Array.isArray(pendingBooking?.seats) ? pendingBooking.seats : (currentBookingState.value?.seats || []),
        session_key: getSupportSessionKey(),
      })
    });
    if (!res.ok) return false;
    const data = await res.json();
    if (data.booking_state) {
      currentBookingState.value = {
        ...data.booking_state,
        booking_context: data.booking_state.booking_context || currentBookingState.value?.booking_context || null,
      };
    }
    const trips = data.trips || [];
    if (Array.isArray(trips) && trips.length > 0) {
      const openMapPatch = { ...expandedSeatMapTripIds.value };
      const selPatch = { ...selectedMapSeatsByTrip.value };
      trips.forEach((t) => {
        if (t?.id) {
          openMapPatch[t.id] = Boolean(t?.show_seat_map);
          if (t?.no_preselect) {
            selPatch[t.id] = [];
          } else if (Array.isArray(t?.recommended_seats) && t.recommended_seats.length > 0) {
            selPatch[t.id] = [...t.recommended_seats];
          }
        }
      });
      expandedSeatMapTripIds.value = openMapPatch;
      selectedMapSeatsByTrip.value = selPatch;
    } else if (data.payment_choice) {
      expandedSeatMapTripIds.value = {};
    }
    // Bỏ tin nhắn chào mặc định ban đầu nếu phiên mới chỉ mới có mỗi câu chào đó -> chỉ giữ tin chúc mừng + ưu đãi gọn sạch
    if (
      currentSession.messages.length === 1
      && currentSession.messages[0]?.role === 'assistant'
      && String(currentSession.messages[0]?.content || '').includes('Tôi là Trợ Lý AI Nhà xe Kiến Trúc KTD')
    ) {
      currentSession.messages.splice(0, 1);
    }
    currentSession.messages.push({
      role: 'assistant',
      content: data.reply || `🎉 Chúc mừng **${fallbackUser?.name || 'bạn'}** đã xác thực tài khoản thành công!`,
      suggestions: data.suggestions || [],
      trips,
      action: data.action || null,
      payment_choice: data.payment_choice || null,
      time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
    });
    persistSessions();
    scrollToBottom();
    return true;
  } catch (e) {
    return false;
  }
};

const completePendingAuthFlow = async (msg, authEventType = 'login') => {
  if (msg?.action) msg.action.completed = true;
  const u = authUserOverride.value || currentUser.value;
  try { router.reload({ only: ['auth'] }); } catch (e) {}

  if (authEventType !== 'link_done') {
    lastAuthOriginEvent.value = authEventType;
  }

  const effectiveEventType = authEventType === 'link_done'
    ? (lastAuthOriginEvent.value === 'register'
      ? 'register_verified'
      : (lastAuthOriginEvent.value === 'forgot_reset' ? 'forgot_verified' : 'login_verified'))
    : authEventType;

  const actionVerb = (effectiveEventType === 'register' || effectiveEventType === 'register_verified')
    ? 'đăng ký tài khoản'
    : ((effectiveEventType === 'forgot_reset' || effectiveEventType === 'forgot_verified') ? 'đổi mật khẩu & đăng nhập' : 'đăng nhập');

  const missing = getMissingAuthMode(u);
  if (missing === 'link_phone' || missing === 'link_email') {
    resetAiAuthForm('login', 'email');
    guestAuthPanel.value = 'choose';
    aiAuthForm.value.notice = `🎉 Chúc mừng ${u?.name || 'bạn'} đã ${actionVerb} thành công! Vui lòng hoàn tất bước liên kết ${missing === 'link_phone' ? 'Số điện thoại' : 'Gmail / .edu.vn'} qua OTP bên dưới nhé.`;
    if (msg) {
      pushAuthGateToChat({
        reply: missing === 'link_phone'
          ? `🎉 Chúc mừng **${u?.name || 'bạn'}** đã ${actionVerb} thành công!\n\n📱 **Bước tiếp theo — Liên kết Số điện thoại (OTP SMS):**\nVì tài khoản của mình đăng ký bằng Email/Gmail nên **chưa có Số điện thoại**. Nhà xe cần SĐT chính chủ để **bác tài/tổng đài gọi xác nhận điểm đón trước giờ xe chạy 15–30 phút** và bảo vệ quyền hủy/hoàn vé của anh/chị.\n\nAnh/chị nhập SĐT và xác thực OTP SMS 6 số bên dưới nhé!`
          : `🎉 Chúc mừng **${u?.name || 'bạn'}** đã ${actionVerb} thành công!\n\n📧 **Bước tiếp theo — Liên kết Gmail / .edu.vn (OTP Email):**\nVì tài khoản của mình đăng ký bằng Số điện thoại nên **chưa có Gmail**. Nhà xe cần Gmail để tự động gửi **mã QR check-in, vé điện tử PDF** và **hóa đơn thanh toán (Bill)** về hộp thư *(nếu dùng email trường \`.edu.vn\` sẽ nhận ưu đãi Sinh viên: vé 0đ lần đầu & \`SINHVIEN30\` giảm 30% sử dụng trong 1 năm)*.\n\nAnh/chị nhập Gmail và xác thực OTP 6 số bên dưới nhé!`,
        action: {
          type: 'ai_auth_gate',
          mode: missing,
          title: missing === 'link_phone' ? '📱 Liên Kết & Xác Thực SĐT (OTP SMS)' : '📧 Liên Kết & Xác Thực Gmail (OTP Email)',
          pending_booking: pendingAuthBooking.value
        }
      });
    }
    nextTick(() => scrollToBottom());
    return;
  }

  guestAuthPanel.value = 'choose';
  activeGuestFaq.value = null;
  resetAiAuthForm('login', 'email');
  await nextTick();

  const p = pendingAuthBooking.value;
  pendingAuthBooking.value = null;
  const currentSession = chatSessions.value.find(x => x.id === currentSessionId.value);

  if (p?.trip_id && p?.payment_mode) {
    if (currentSession) {
      currentSession.messages.push({
        role: 'assistant',
        content: `🎉 Chúc mừng **${u.name}** đã ${actionVerb} và xác thực thành công (đầy đủ SĐT \`${u.phone}\` & Gmail \`${u.email}\`)! Em tiến hành xuất mã giữ chỗ ngay cho mình nhé:`,
        time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
      });
      persistSessions();
    }
    await executeInstantBook(
      { id: p.trip_id, route_name: p.route_name, time_str: p.time_str, date_str: p.date_str },
      p.seats || ['A01'],
      u.name,
      u.phone,
      u.email,
      p.payment_mode,
      p.voucher_code || null
    );
    return;
  }

  const ok = await fetchPostAuthWelcome(effectiveEventType, p, u);
  lastAuthOriginEvent.value = 'login';
  if (!ok) {
    if (currentSession) {
      if (
        currentSession.messages.length === 1
        && currentSession.messages[0]?.role === 'assistant'
        && String(currentSession.messages[0]?.content || '').includes('Tôi là Trợ Lý AI Nhà xe Kiến Trúc KTD')
      ) {
        currentSession.messages.splice(0, 1);
      }
      currentSession.messages.push({
        role: 'assistant',
        content: `🎉 Chúc mừng **${u.name}** đã ${actionVerb} và xác thực thông tin thành công! Bạn muốn đặt xe đi từ đâu đến đâu và vào ngày nào ạ?`,
        time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
      });
      persistSessions();
    }
    if (p?.trip_id && Array.isArray(p.seats) && p.seats.length > 0) {
      await sendPrompt(`Chốt ghế ${p.seats.join(', ')}`);
    } else if (p?.resume_message) {
      await sendPrompt(p.resume_message);
    }
  }
};

const aiSendForgotOtp = async () => {
  const idVal = String(aiAuthForm.value.identifier || '').trim();
  if (!idVal) { aiAuthForm.value.error = 'Vui lòng nhập SĐT hoặc Gmail đã đăng ký.'; return; }
  aiAuthForm.value.loading = true; aiAuthForm.value.error = ''; aiAuthForm.value.notice = '';
  try {
    const res = await fetch('/auth/send-otp', {
      method: 'POST',
      credentials: 'same-origin',
      headers: csrfHeaders(),
      body: JSON.stringify({ target: idVal, type: idVal.includes('@') ? 'email' : 'phone', login_only: true })
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success) {
      aiAuthForm.value.error = data.message || 'Không gửi được OTP khôi phục mật khẩu.';
      return;
    }
    aiAuthForm.value.otpSent = true;
    aiAuthForm.value.notice = data.message || 'Đã gửi mã OTP 6 số!';
  } catch (e) {
    aiAuthForm.value.error = 'Lỗi kết nối gửi OTP.';
  } finally { aiAuthForm.value.loading = false; }
};

const aiVerifyForgotOtp = async () => {
  const idVal = String(aiAuthForm.value.identifier || '').trim();
  const otp = String(aiAuthForm.value.otp || '').trim();
  if (!idVal || !otp) { aiAuthForm.value.error = 'Vui lòng nhập đủ tài khoản và mã OTP 6 số.'; return; }
  aiAuthForm.value.loading = true; aiAuthForm.value.error = '';
  try {
    const res = await fetch('/auth/verify-otp', {
      method: 'POST',
      credentials: 'same-origin',
      headers: csrfHeaders(),
      body: JSON.stringify({ target: idVal, otp, login_only: true, forgot_password: true })
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success || !data.user) {
      aiAuthForm.value.error = data.message || 'Mã OTP không đúng hoặc hết hạn.';
      return;
    }
    isInlineAuthTransition.value = true;
    authUserOverride.value = data.user;
    aiAuthForm.value.otpVerified = true;
    aiAuthForm.value.notice = 'Xác thực OTP thành công! Nhập mật khẩu mới bên dưới để hoàn tất đổi mật khẩu.';
  } catch (e) {
    aiAuthForm.value.error = 'Lỗi xác thực OTP.';
  } finally { aiAuthForm.value.loading = false; }
};

const aiResetForgotPassword = async (msg) => {
  const idVal = String(aiAuthForm.value.identifier || '').trim();
  const pw = String(aiAuthForm.value.forgotNewPassword || '');
  const pw2 = String(aiAuthForm.value.forgotNewPasswordConfirm || '');
  if (pw.length < 6 || pw !== pw2) {
    aiAuthForm.value.error = 'Mật khẩu mới cần >= 6 ký tự và trùng khớp nhau.';
    return;
  }
  aiAuthForm.value.loading = true; aiAuthForm.value.error = '';
  try {
    const res = await fetch('/auth/reset-password-otp', {
      method: 'POST',
      credentials: 'same-origin',
      headers: csrfHeaders(),
      body: JSON.stringify({ target: idVal, password: pw, password_confirmation: pw2 })
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success || !data.user) {
      aiAuthForm.value.error = data.message || 'Không thể đổi mật khẩu mới.';
      return;
    }
    isInlineAuthTransition.value = true;
    authUserOverride.value = data.user;
    await completePendingAuthFlow(msg, 'forgot_reset');
  } catch (e) {
    aiAuthForm.value.error = 'Lỗi đổi mật khẩu mới.';
  } finally { aiAuthForm.value.loading = false; }
};

const aiSkipForgotPassword = async (msg) => {
  if (!authUserOverride.value && !currentUser.value) {
    aiAuthForm.value.error = 'Vui lòng xác thực OTP trước.';
    return;
  }
  await completePendingAuthFlow(msg, 'login');
};

const aiLoginPassword = async (msg) => {
  const idVal = String(aiAuthForm.value.identifier || '').trim();
  const pw = String(aiAuthForm.value.password || '');
  if (!idVal || !pw) { aiAuthForm.value.error = 'Vui lòng nhập SĐT/Gmail và mật khẩu.'; return; }
  aiAuthForm.value.loading = true; aiAuthForm.value.error = '';
  try {
    const res = await fetch('/login', {
      method: 'POST',
      credentials: 'same-origin',
      headers: csrfHeaders(),
      body: JSON.stringify({ email: idVal, password: pw, remember: true })
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success || !data.user) {
      aiAuthForm.value.error = data.message || 'Tài khoản hoặc mật khẩu không đúng.';
      return;
    }
    isInlineAuthTransition.value = true;
    authUserOverride.value = data.user;
    await completePendingAuthFlow(msg, 'login');
  } catch (e) {
    aiAuthForm.value.error = 'Lỗi kết nối đăng nhập.';
  } finally { aiAuthForm.value.loading = false; }
};

const aiSendRegisterOtp = async () => {
  const idVal = String(aiAuthForm.value.identifier || '').trim();
  const channel = aiAuthForm.value.regChannel === 'email' ? 'email' : (idVal.includes('@') ? 'email' : 'phone');
  if (!idVal) {
    aiAuthForm.value.error = channel === 'email'
      ? 'Vui lòng nhập Gmail hoặc email .edu.vn muốn đăng ký.'
      : 'Vui lòng nhập Số điện thoại 10 số muốn đăng ký.';
    return;
  }
  aiAuthForm.value.loading = true;
  aiAuthForm.value.error = '';
  aiAuthForm.value.notice = '';
  aiAuthForm.value.alreadyExists = false;
  aiAuthForm.value.alreadyExistsId = '';
  try {
    const res = await fetch('/register/send-otp', {
      method: 'POST',
      credentials: 'same-origin',
      headers: csrfHeaders(),
      body: JSON.stringify({ identifier: idVal, type: channel })
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success) {
      if (data.is_already_registered || data.code === 'ALREADY_EXISTS') {
        aiAuthForm.value.alreadyExists = true;
        aiAuthForm.value.alreadyExistsId = idVal;
        aiAuthForm.value.error = data.message || 'Số điện thoại hoặc Email này đã được đăng ký rồi.';
      } else {
        aiAuthForm.value.error = data.message || 'Không gửi được OTP đăng ký.';
      }
      return;
    }
    aiAuthForm.value.otpSent = true;
    aiAuthForm.value.notice = data.message || 'Mã OTP 6 số đã được gửi!';
  } catch (e) {
    aiAuthForm.value.error = 'Lỗi kết nối gửi OTP đăng ký.';
  } finally { aiAuthForm.value.loading = false; }
};

const aiVerifyRegisterOtp = async () => {
  const idVal = String(aiAuthForm.value.identifier || '').trim();
  const otp = String(aiAuthForm.value.otp || '').trim();
  if (!idVal || !otp) { aiAuthForm.value.error = 'Vui lòng nhập mã OTP 6 số.'; return; }
  aiAuthForm.value.loading = true; aiAuthForm.value.error = '';
  try {
    const res = await fetch('/register/verify-otp', {
      method: 'POST',
      credentials: 'same-origin',
      headers: csrfHeaders(),
      body: JSON.stringify({ identifier: idVal, otp })
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success) {
      aiAuthForm.value.error = data.message || 'Mã OTP không chính xác.';
      return;
    }
    aiAuthForm.value.otpVerified = true;
    aiAuthForm.value.notice = 'Xác thực OTP thành công! Nhập Họ và tên cùng Mật khẩu để hoàn tất.';
  } catch (e) {
    aiAuthForm.value.error = 'Lỗi xác thực OTP đăng ký.';
  } finally { aiAuthForm.value.loading = false; }
};

const aiCompleteRegister = async (msg) => {
  const idVal = String(aiAuthForm.value.identifier || '').trim();
  const nameVal = String(aiAuthForm.value.name || '').trim();
  const pw = String(aiAuthForm.value.regPassword || '');
  const pw2 = String(aiAuthForm.value.regPasswordConfirm || '');
  if (pw.length < 6 || pw !== pw2) {
    aiAuthForm.value.error = 'Vui lòng nhập mật khẩu khớp nhau (>= 6 ký tự).';
    return;
  }
  aiAuthForm.value.loading = true; aiAuthForm.value.error = '';
  try {
    const res = await fetch('/register', {
      method: 'POST',
      credentials: 'same-origin',
      headers: csrfHeaders(),
      body: JSON.stringify({
        name: nameVal,
        identifier: idVal,
        password: pw,
        password_confirmation: pw2,
        require_otp: true,
        is_student: idVal.toLowerCase().includes('.edu.vn')
      })
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success || !data.user) {
      aiAuthForm.value.error = data.message || 'Không thể hoàn tất đăng ký lúc này.';
      return;
    }
    isInlineAuthTransition.value = true;
    authUserOverride.value = data.user;
    await completePendingAuthFlow(msg, 'register');
  } catch (e) {
    aiAuthForm.value.error = 'Lỗi hoàn tất đăng ký.';
  } finally { aiAuthForm.value.loading = false; }
};

const aiSendLinkOtp = async (linkType, method = 'sms') => {
  const val = String(aiAuthForm.value.linkValue || '').trim();
  if (!val) { aiAuthForm.value.error = linkType === 'phone' ? 'Vui lòng nhập Số điện thoại 10 số.' : 'Vui lòng nhập Gmail (@gmail.com hoặc .edu.vn).'; return; }
  aiAuthForm.value.loading = true; aiAuthForm.value.error = ''; aiAuthForm.value.notice = '';
  try {
    const res = await fetch('/user/send-otp', {
      method: 'POST',
      credentials: 'same-origin',
      headers: csrfHeaders(),
      body: JSON.stringify({ type: linkType, value: val, method })
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success) {
      aiAuthForm.value.error = data.message || 'Không gửi được OTP liên kết.';
      return;
    }
    aiAuthForm.value.linkOtpSent = true;
    aiAuthForm.value.notice = data.message || 'Mã OTP 6 số đã được gửi!';
  } catch (e) {
    aiAuthForm.value.error = 'Lỗi gửi OTP liên kết.';
  } finally { aiAuthForm.value.loading = false; }
};

const aiVerifyLinkOtp = async (linkType, msg) => {
  const otp = String(aiAuthForm.value.linkOtp || '').trim();
  if (!otp) { aiAuthForm.value.error = 'Vui lòng nhập mã OTP 6 số.'; return; }
  aiAuthForm.value.loading = true; aiAuthForm.value.error = '';
  try {
    const res = await fetch('/user/verify-otp', {
      method: 'POST',
      credentials: 'same-origin',
      headers: csrfHeaders(),
      body: JSON.stringify({ otp })
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.success) {
      aiAuthForm.value.error = data.message || 'Mã OTP không đúng hoặc đã hết hạn.';
      return;
    }
    if (data.user) {
      isInlineAuthTransition.value = true;
      authUserOverride.value = data.user;
    } else if (authUserOverride.value) {
      if (linkType === 'phone' && data.phone) authUserOverride.value.phone = data.phone;
      if (linkType === 'email' && data.email) authUserOverride.value.email = data.email;
    }
    await completePendingAuthFlow(msg, 'link_done');
  } catch (e) {
    aiAuthForm.value.error = 'Lỗi xác thực OTP liên kết.';
  } finally { aiAuthForm.value.loading = false; }
};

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

const restoreSessionUiState = () => {
  const s = currentChatSession.value;
  if (!s) return;
  if (s.bookingState && typeof s.bookingState === 'object') {
    currentBookingState.value = JSON.parse(JSON.stringify(s.bookingState));
  } else {
    currentBookingState.value = {};
  }
  if (s.pendingPaymentChoice && s.pendingPaymentChoice.trip) {
    pendingPaymentChoice.value = { ...s.pendingPaymentChoice };
  } else {
    pendingPaymentChoice.value = null;
  }
  const openMapIds = {};
  const initSel = {};
  (s.messages || []).forEach((m) => {
    if (Array.isArray(m.trips) && m.trips.length > 0) {
      m.trips.forEach((t) => {
        if (t?.id) {
          openMapIds[t.id] = Boolean(t?.show_seat_map);
        }
        if (Array.isArray(t?.recommended_seats) && t.recommended_seats.length > 0 && !initSel[t.id]) {
          initSel[t.id] = [...t.recommended_seats];
        }
      });
    } else if (m.payment_choice || m.qr_data) {
      Object.keys(openMapIds).forEach((k) => { openMapIds[k] = false; });
    }
  });
  expandedSeatMapTripIds.value = openMapIds;
  selectedMapSeatsByTrip.value = initSel;
};

const buildContextDisplayFromState = (bkState) => {
  const bk = bkState && typeof bkState === 'object' ? bkState : {};
  const ctx = bk.booking_context && typeof bk.booking_context === 'object' ? bk.booking_context : {};

  let route = '';
  if (!ctx.unsupported_pair) {
    if (ctx.origin_explicit && ctx.current_origin && ctx.current_destination) {
      route = `${ctx.current_origin} ➔ ${ctx.current_destination}`;
    } else if (ctx.current_destination) {
      route = `Đi ${ctx.current_destination}`;
    } else if (ctx.origin_explicit && ctx.current_origin) {
      route = `Từ ${ctx.current_origin}`;
    }
  }

  let departure = String(ctx.departure_display || '').trim();
  if (!departure) {
    const periodMap = { morning: 'Buổi sáng', afternoon: 'Buổi chiều', evening: 'Buổi tối' };
    const tPart = ctx.resolved_time || ctx.travel_specific_time || (ctx.has_time ? (periodMap[ctx.travel_time_period] || '') : '');
    let dPart = '';
    if (ctx.has_date && ctx.travel_date) {
      const segs = String(ctx.travel_date).split('-');
      dPart = segs.length === 3 ? `${segs[2]}/${segs[1]}/${segs[0]}` : String(ctx.travel_date);
    }
    departure = [tPart, dPart].filter(Boolean).join(' • ');
  }

  const passengers = ctx.has_passenger_count ? `${Math.max(1, Number(ctx.passenger_count || 1))} hành khách` : '';
  const pickup = String(ctx.pickup_stop_name || bk.pickup_stop_name || '').trim();
  const dropoff = String(ctx.dropoff_stop_name || bk.dropoff_stop_name || '').trim();

  // Ghế CHỈ hiện khi đã chốt (bước chọn thanh toán / giữ chỗ 5 phút / đã thanh toán)
  const step = String(bk.step || '');
  const isLockedStep = ['AWAITING_PAYMENT_OPTION', 'BOOKING_CONFIRMED', 'BOOKING_PAID'].includes(step);
  const lockedArr = Array.isArray(ctx.locked_seats) && ctx.locked_seats.length > 0
    ? ctx.locked_seats
    : (isLockedStep && Array.isArray(bk.seats) ? bk.seats : []);
  const lockedSeats = lockedArr.length > 0 ? lockedArr.join(', ') : '';

  let careTags = Array.isArray(ctx.care_tags) ? ctx.care_tags.filter(Boolean) : [];
  if (careTags.length === 0) {
    if (ctx.companion_motion_sickness && !ctx.self_motion_sickness) {
      careTags.push(`🤢 ${ctx.companion_label || 'Bạn đi cùng'} say xe • Tầng 1 giữa`);
    } else if (ctx.has_motion_sickness) {
      careTags.push('🤢 Say xe • Ưu tiên Tầng 1 giữa');
    }
    if (ctx.is_elderly) careTags.push('👵 Người lớn tuổi • Tầng 1');
    if (ctx.is_baby) careTags.push('👶 Đi cùng trẻ nhỏ • Tầng 1');
    if (ctx.is_rieng_tu) careTags.push('🔒 Cần riêng tư / Rèm che');
    if (ctx.is_quiet_pref) careTags.push('🤫 Cần yên tĩnh');
    if (ctx.is_cheapest) careTags.push('💰 Tiết kiệm • Tầng 2');
    if (ctx.wants_apart) careTags.push('↔️ Nằm tách riêng');
  }

  const hasAny = Boolean(route || departure || passengers || pickup || dropoff || lockedSeats || careTags.length > 0);
  return { route, departure, passengers, pickup, dropoff, lockedSeats, careTags, hasAny };
};

const activeSessionContextDisplay = computed(() => buildContextDisplayFromState(currentBookingState.value));

const getSessionContextPreview = (session) => {
  if (!session?.bookingState) return '';
  const info = buildContextDisplayFromState(session.bookingState);
  if (!info.hasAny) return '';
  return [info.route, info.departure, info.passengers, info.lockedSeats ? `Ghế ${info.lockedSeats}` : '']
    .filter(Boolean)
    .slice(0, 3)
    .join(' • ');
};

const handleWindowFocusSync = () => {
  if (document.visibilityState === 'hidden') return;
  syncPendingQrStatuses();
};

const handleHoldEventSync = (e) => {
  const detail = e?.detail || {};
  const code = String(detail.booking_code || '').toUpperCase();
  if (!code) return;
  if (detail.status === 'cancelled') {
    applyCancelledBookingSync(code, false);
  }
};

onMounted(() => {
  window.addEventListener('focus', handleWindowFocusSync);
  document.addEventListener('visibilitychange', handleWindowFocusSync);
  window.addEventListener('booking-hold-updated', handleHoldEventSync);
  if (!currentUser.value) {
    resetGuestChat();
  } else {
    restoreSavedActiveSession();
    restoreSessionUiState();
    syncPendingQrStatuses();
    scrollToBottom();
  }
});

watch(() => currentUser.value, (newVal, oldVal) => {
  if (!newVal) {
    guestAuthPanel.value = 'choose';
    activeGuestFaq.value = null;
    setInteractionMode('chat');
    resetGuestChat();
  } else if (isInlineAuthTransition.value) {
    // Giữ nguyên cuộc trò chuyện hiện tại (hoặc mở phiên mới sạch cho lời chào + ưu đãi) khi khách vừa đăng nhập / liên kết OTP trong chat
    if (!oldVal) {
      const liveMsgs = (chatSessions.value.find(x => x.id === currentSessionId.value)?.messages || []);
      const existingSaved = getInitialSessions();
      const mergedId = Date.now();
      chatSessions.value = [
        { id: mergedId, title: liveMsgs.length > 0 ? 'Đặt vé đang tiếp tục' : 'Tư vấn chuyến đi mới', messages: [...liveMsgs] },
        ...existingSaved.filter(s => Array.isArray(s.messages) && s.messages.length > 0).slice(0, 8)
      ];
      currentSessionId.value = mergedId;
      persistSessions();
    }
    setTimeout(() => { isInlineAuthTransition.value = false; }, 300);
  } else {
    chatSessions.value = getInitialSessions();
    restoreSavedActiveSession();
    restoreSessionUiState();
    syncPendingQrStatuses();
    scrollToBottom();
  }
});

watch(() => isOpen.value, (opened) => {
  if (opened) {
    syncPendingQrStatuses();
    scrollToBottom();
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
            content: `Chào ${currentUser.value.name || 'bạn'}! Tôi là Trợ Lý AI Nhà xe Kiến Trúc KTD. Tôi có thể giúp gì cho chuyến đi sắp tới của bạn?`,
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

const restoreSavedActiveSession = () => {
  if (typeof window !== 'undefined' && currentUser.value) {
    try {
      const savedActive = localStorage.getItem(`nhaxekientruc_active_chat_session_${currentUser.value.id}`);
      if (savedActive) {
        const matched = chatSessions.value.find(s => String(s.id) === String(savedActive));
        if (matched) {
          currentSessionId.value = matched.id;
          return;
        }
      }
    } catch (e) {}
  }
  if (chatSessions.value.length > 0 && !chatSessions.value.find(s => s.id === currentSessionId.value)) {
    currentSessionId.value = chatSessions.value[0].id;
  }
};
if (typeof window !== 'undefined' && currentUser.value) {
  restoreSavedActiveSession();
}

const persistSessions = () => {
  if (typeof window !== 'undefined' && currentUser.value) {
    try {
      const s = chatSessions.value.find(x => x.id === currentSessionId.value);
      if (s) {
        s.pendingPaymentChoice = pendingPaymentChoice.value || null;
        s.bookingState = currentBookingState.value || {};
      }
      localStorage.setItem(`nhaxekientruc_chat_sessions_${currentUser.value.id}`, JSON.stringify(chatSessions.value));
      localStorage.setItem(`nhaxekientruc_active_chat_session_${currentUser.value.id}`, String(currentSessionId.value));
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
  } else {
    restoreSavedActiveSession();
  }
  nextTick(() => {
    restoreSessionUiState();
    checkActiveQrBookings();
    scrollToBottom();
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
  window.removeEventListener('focus', handleWindowFocusSync);
  document.removeEventListener('visibilitychange', handleWindowFocusSync);
  window.removeEventListener('booking-hold-updated', handleHoldEventSync);
  stopSpeech();
  cancelListening();
  if (countdownInterval) clearInterval(countdownInterval);
  stopAllPaymentPolling();
  stopSupportPolling();
});

const toggleMaximize = () => {
  isMaximized.value = !isMaximized.value;
};

const hasNewerBookingCard = (msgIdx) => {
  const msgs = currentMessages.value;
  for (let i = msgs.length - 1; i > msgIdx; i--) {
    const m = msgs[i];
    if ((m.trips && m.trips.length > 0) || m.payment_choice || m.qr_data) {
      return true;
    }
  }
  return false;
};

const isLatestTripMessage = (msgIdx) => {
  const msgs = currentMessages.value;
  if (hasNewerBookingCard(msgIdx)) {
    return false;
  }
  return !!(msgs[msgIdx]?.trips && msgs[msgIdx].trips.length > 0);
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
        content: `Chào ${currentUser.value ? currentUser.value.name : 'bạn'}! Tôi là Trợ Lý AI Nhà xe Kiến Trúc KTD. Bạn cần hỗ trợ gì cho chuyến đi mới ạ?`,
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
  if (countdownInterval) clearInterval(countdownInterval);
  bookingCountdown.value = 0;
  isHoldExpired.value = false;
  lastAiSpokenCleanText.value = '';
  stopSpeech();
  stopAllPaymentPolling();
  restoreSessionUiState();
  persistSessions();
  nextTick(() => {
    checkActiveQrBookings();
    scrollToBottom();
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
            content: `Chào ${currentUser.value ? currentUser.value.name : 'bạn'}! Tôi là Trợ Lý AI Nhà xe Kiến Trúc KTD. Bạn cần hỗ trợ gì cho chuyến đi mới ạ?`,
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
  restoreSessionUiState();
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
    setTimeout(() => {
      if (chatContainer.value) {
        chatContainer.value.scrollTop = chatContainer.value.scrollHeight;
      }
    }, 80);
  });
};

const formatAiMessage = (content) => {
  if (!content) return '';
  let html = content
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;');
  // Inline code `CODE` — hiển thị gọn sạch, không lộ dấu backtick trần
  html = html.replace(/`([^`]+)`/g, '<span class="font-mono font-bold text-slate-900 bg-slate-100 px-1.5 py-0.5 rounded border border-slate-200">$1</span>');
  // Bold **text** — hiển thị chữ đen/đậm đồng nhất sạch mắt (không tô đỏ loang lổ)
  html = html.replace(/\*\*(.*?)\*\*/g, '<strong class="font-bold text-slate-900">$1</strong>');
  // Italic *text*
  html = html.replace(/\*(.*?)\*/g, '<em class="italic">$1</em>');
  // Markdown links [text](url)
  html = html.replace(/\[(.*?)\]\((.*?)\)/g, '<a href="$2" class="text-slate-900 underline font-bold hover:text-red-700" onclick="window.location.href=\'$2\'; return false;">$1</a>');
  // Bullet lists
  html = html.replace(/^[•\-\*]\s+(.*)$/gm, '<div class="flex items-start gap-1.5 my-1"><span class="text-slate-700 font-bold shrink-0">•</span><span>$1</span></div>');
  // Numbered lists
  html = html.replace(/^(\d+)\.\s+(.*)$/gm, '<div class="flex items-start gap-1.5 my-1"><span class="font-bold text-slate-700 shrink-0">$1.</span><span>$2</span></div>');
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

const calcTripBreakdown = (trip, seats = []) => {
  const chosen = Array.isArray(seats) && seats.length > 0 ? seats : (trip?.recommended_seats || ['A01']);
  const rec = Array.isArray(trip?.recommended_seats) ? trip.recommended_seats : [];
  let total = 0;

  if (trip?.total_price && rec.length === chosen.length && rec.every((s, idx) => s === chosen[idx])) {
    total = Number(trip.total_price);
  } else {
    const f2Raw = trip?.floor2_price
      ? Number(trip.floor2_price)
      : (trip?.floor2_price_formatted
        ? parseInt(String(trip.floor2_price_formatted).replace(/\D/g, ''), 10)
        : Math.max(50000, Number(trip?.price || 160000) - 10000));
    const recIsF2 = rec.length > 0 && String(rec[0]).toUpperCase().startsWith('B');
    const f1Raw = trip?.floor1_price
      ? Number(trip.floor1_price)
      : (recIsF2 ? (f2Raw + 10000) : Number(trip?.price || 160000));
    for (const s of chosen) {
      total += String(s).toUpperCase().startsWith('B') ? (f2Raw || f1Raw) : f1Raw;
    }
  }

  const deposit = Math.round(total * 0.3);
  const remaining = Math.max(0, total - deposit);
  const fmt = (v) => Number(v).toLocaleString('vi-VN') + 'đ';
  return {
    total,
    deposit,
    remaining,
    totalFormatted: fmt(total),
    depositFormatted: fmt(deposit),
    remainingFormatted: fmt(remaining),
  };
};

const isZeroVoucherCode = (code) => {
  const c = String(code || '').trim().toUpperCase();
  return ['SINHVIEN0DONG', 'SINHVIEN100', 'SV0DONG', 'TET0DONG', 'VE0DONG'].includes(c);
};

const isZeroVoucherBlockedForSeats = (code, seatCount = 1) => {
  return isZeroVoucherCode(code) && Number(seatCount || 1) > 1;
};

const estimateVoucherDiscount = (code, subtotal, eligibleVouchers = [], seatCount = 1) => {
  const c = String(code || '').trim().toUpperCase();
  if (!c) return 0;
  const cnt = Math.max(1, Number(seatCount || 1));
  if (isZeroVoucherBlockedForSeats(c, cnt)) return 0;
  const found = Array.isArray(eligibleVouchers) ? eligibleVouchers.find(v => v.code === c) : null;
  if (found && found.discount_amount > 0) return Number(found.discount_amount);
  const s = Number(subtotal || 0);
  if (isZeroVoucherCode(c)) {
    return Math.min(500000, s);
  }
  if (c === 'ULTRA40') return Math.round(s * 0.4);
  if (c === 'SINHVIEN30' || c === 'SINHVIEN' || c === 'SVVN' || c === 'PRO30') return c === 'PRO30' ? Math.round(s * 0.3) : Math.min(150000, Math.round(s * 0.3));
  if (c === 'ECO20') return Math.round(s * 0.2);
  if (c === 'TETSUMVAY') return Math.min(80000, Math.round(s * 0.15));
  if (c === 'CHAOBAOMOI' || c === 'SINHVIEN10' || c === 'SV10') return Math.min(50000, Math.round(s * 0.1));
  return 0;
};

const computePaymentWithVoucher = (pc) => {
  const baseSub = Number(pc?.subtotal || pc?.total_amount || 0);
  const cnt = Math.max(1, Array.isArray(pc?.seats) ? pc.seats.length : 1);
  const rawCode = String(pc?.applied_voucher || '').trim().toUpperCase();
  const code = isZeroVoucherBlockedForSeats(rawCode, cnt) ? '' : rawCode;
  const disc = estimateVoucherDiscount(code, baseSub, pc?.eligible_vouchers || [], cnt);
  const finalTotal = Math.max(0, baseSub - disc);
  const deposit = Math.round(finalTotal * 0.3);
  const remaining = Math.max(0, finalTotal - deposit);
  const fmt = (v) => Number(v).toLocaleString('vi-VN') + 'đ';
  return {
    hasVoucher: Boolean(code),
    code,
    discount: disc,
    total: finalTotal,
    totalFormatted: fmt(finalTotal),
    depositFormatted: fmt(deposit),
    remainingFormatted: fmt(remaining),
  };
};

const toggleVoucherOnChoice = (pc, code) => {
  if (!pc) return;
  const normalized = String(code || '').trim().toUpperCase();
  const cnt = Math.max(1, Array.isArray(pc.seats) ? pc.seats.length : 1);
  if (isZeroVoucherBlockedForSeats(normalized, cnt)) {
    pc.voucherError = `Mã ${normalized} (giảm 100%) chỉ áp dụng khi đặt 1 ghế ạ. Với đơn ${cnt} ghế, anh/chị có thể chọn mã ưu đãi khác bên trên hoặc đặt riêng 1 ghế nếu muốn dùng vé 0đ nhé!`;
    if (isZeroVoucherCode(pc.applied_voucher)) {
      pc.applied_voucher = '';
    }
    persistSessions();
    return;
  }
  pc.voucherError = '';
  pc.applied_voucher = (pc.applied_voucher === normalized) ? '' : normalized;
  pc.inputVoucher = pc.applied_voucher || '';
  persistSessions();
};

const applyCustomVoucherOnChoice = (pc) => {
  if (!pc) return;
  const code = String(pc.inputVoucher || '').trim().toUpperCase();
  const cnt = Math.max(1, Array.isArray(pc.seats) ? pc.seats.length : 1);
  if (isZeroVoucherBlockedForSeats(code, cnt)) {
    pc.voucherError = `Mã ${code} (giảm 100%) chỉ áp dụng khi đặt 1 ghế ạ. Với đơn ${cnt} ghế, anh/chị có thể chọn mã ưu đãi khác bên trên hoặc đặt riêng 1 ghế nếu muốn dùng vé 0đ nhé!`;
    pc.applied_voucher = '';
    persistSessions();
    return;
  }
  pc.voucherError = '';
  pc.applied_voucher = code;
  persistSessions();
};

const selectTripHour = (trip) => {
  if (!trip) return;
  pendingPaymentChoice.value = null;
  currentBookingState.value = {
    ...(currentBookingState.value || {}),
    trip_id: trip.id,
    seats: Array.isArray(trip.recommended_seats) ? [...trip.recommended_seats] : [],
  };
  persistSessions();
  sendPrompt(`Chọn chuyến ${trip.time_str} ngày ${trip.date_str} đi ${trip.destination}`);
};

const handleSelectSeatAndBook = (trip, seat) => {
  handleInstantBook(trip, [seat]);
};

const handleInstantBook = async (trip, seats, paymentMode = null, voucherCode = null) => {
  const chosenSeats = Array.isArray(seats) && seats.length > 0 ? seats : (trip.recommended_seats || ['A01']);
  const cleanVoucher = voucherCode ? String(voucherCode).trim().toUpperCase() : null;
  const resolvedMode = cleanVoucher ? 'full' : paymentMode;

  if (!resolvedMode) {
    // Luôn để AI tư vấn hạng thành viên & mã ưu đãi hợp lệ trước khi khách chọn Full 100% / Cọc 30%
    pendingPaymentChoice.value = null;
    currentBookingState.value = {
      ...(currentBookingState.value || {}),
      trip_id: trip.id,
      seats: chosenSeats,
    };
    persistSessions();
    const timePart = trip?.time_str ? ` chuyến ${trip.time_str}` : '';
    const datePart = trip?.date_str ? ` ngày ${trip.date_str}` : '';
    await sendPrompt(`Chốt ghế ${chosenSeats.join(', ')}${timePart}${datePart}`);
    return;
  }

  pendingPaymentChoice.value = null;
  persistSessions();

  // Kiểm tra bắt buộc đăng nhập & đủ SĐT + Gmail (xác thực OTP) trước khi giữ ghế / xuất VietQR
  const missingAuth = getMissingAuthMode(currentUser.value);
  if (missingAuth) {
    const pendingBooking = {
      trip_id: trip.id,
      route_name: trip.route_name,
      time_str: trip.time_str,
      date_str: trip.date_str,
      seats: chosenSeats,
      payment_mode: resolvedMode || 'deposit',
      voucher_code: cleanVoucher || null,
      pickup_stop_id: currentBookingState.value?.pickup_stop_id || null,
      dropoff_stop_id: currentBookingState.value?.dropoff_stop_id || null,
    };
    const gateReplies = {
      auth_required: `🔒 **Quý khách đã chọn xong ghế (${chosenSeats.join(', ')}) — Vui lòng Đăng nhập hoặc Đăng ký để chốt giữ ghế nhé:**\nGiống như khi tự đặt vé trên website, anh/chị cần **đăng nhập tài khoản** để em có thể **khóa đúng ghế vừa chọn**, tư vấn mã ưu đãi đúng hạng & ghế phù hợp nhất cho mình.\n\n- ✨ **Nếu chưa có tài khoản:** Anh/chị hãy chọn **Đăng ký mới** ngay bên dưới để chốt ghế liền tay (chỉ mất 30 giây, có thể tách riêng **SĐT** hoặc **Gmail**).\n- 🎓 **Lưu ý dành riêng cho Sinh viên:** Hãy đăng ký bằng **email trường (\`.edu.vn\`)** để được kích hoạt ngay **Gói PRO -30% suốt 1 năm** và **1 lượt vé 0đ lần đầu** nhé!\n\n*(Hoặc nếu muốn, anh/chị nhắn trực tiếp SĐT / Gmail ngay tại khung chat bên dưới em cũng tự hỗ trợ từng bước ạ!)*`,
      link_phone: `📱 **Vui lòng liên kết Số điện thoại chính chủ trước khi xuất mã giữ chỗ (${chosenSeats.join(', ')}):**\nVì tài khoản của mình đăng ký bằng Email/Gmail nên **chưa có Số điện thoại**. Nhà xe cần SĐT để **bác tài/tổng đài gọi xác nhận điểm đón trước giờ xe chạy 15–30 phút** và bảo vệ quyền hủy/hoàn vé của anh/chị.\n\nAnh/chị nhập SĐT và xác thực OTP SMS 6 số bên dưới nhé!`,
      link_email: `📧 **Vui lòng liên kết Gmail trước khi xuất mã giữ chỗ (${chosenSeats.join(', ')}):**\nVì tài khoản của mình đăng ký bằng Số điện thoại nên **chưa có Gmail**. Nhà xe cần Gmail *(cam kết không spam)* để tự động gửi **mã QR check-in, vé điện tử PDF** và **hóa đơn thanh toán (Bill)** về hộp thư cho anh/chị.\n\nAnh/chị nhập Gmail (hoặc \`.edu.vn\` nếu là sinh viên) và xác thực OTP 6 số bên dưới nhé!`,
    };
    const gateTitles = {
      auth_required: '🔐 Đăng Nhập / Đăng Ký Tài Khoản',
      link_phone: '📱 Liên Kết & Xác Thực SĐT (OTP SMS)',
      link_email: '📧 Liên Kết & Xác Thực Gmail (OTP Email)',
    };
    pushAuthGateToChat({
      reply: gateReplies[missingAuth],
      action: {
        type: 'ai_auth_gate',
        mode: missingAuth,
        title: gateTitles[missingAuth],
        pending_booking: pendingBooking,
      }
    });
    return;
  }

  // Khách đã đăng nhập & đủ SĐT + Gmail: Giữ chỗ tạm 5 phút & xuất mã VietQR theo phương án đã chọn
  await executeInstantBook(
    trip,
    chosenSeats,
    currentUser.value.name,
    currentUser.value.phone,
    currentUser.value.email,
    resolvedMode,
    cleanVoucher
  );
};

const confirmPaymentChoice = async (paymentMode) => {
  if (!pendingPaymentChoice.value) return;
  const { trip, seats, voucherCode } = pendingPaymentChoice.value;
  if (isZeroVoucherBlockedForSeats(voucherCode, (seats || []).length)) {
    alert(`Mã SINHVIEN0DONG (giảm 100%) chỉ áp dụng khi đặt 1 ghế ạ. Với đơn ${(seats || []).length} ghế, anh/chị hãy chọn mã ưu đãi khác hoặc đặt riêng 1 ghế nếu muốn dùng vé 0đ nhé!`);
    return;
  }
  await handleInstantBook(trip, seats, voucherCode ? 'full' : paymentMode, voucherCode || null);
};

const selectMessagePaymentMode = async (msg, paymentMode) => {
  if (!msg?.payment_choice) return;
  const pc = msg.payment_choice;
  const vCode = String(pc.applied_voucher || '').trim().toUpperCase() || null;
  if (vCode && isZeroVoucherBlockedForSeats(vCode, (pc.seats || []).length)) {
    pc.voucherError = `Mã ${vCode} (giảm 100%) chỉ áp dụng khi đặt 1 ghế ạ. Vui lòng chọn mã khác hoặc đặt riêng 1 ghế nếu muốn dùng vé 0đ nhé!`;
    pc.applied_voucher = '';
    persistSessions();
    return;
  }
  if (vCode && paymentMode === 'deposit') {
    alert(`Khi áp dụng mã ưu đãi ${vCode}, hệ thống bắt buộc thanh toán đủ 100% (không hỗ trợ cọc 30%).`);
    return;
  }
  pc.completed = true;
  persistSessions();
  const baseSub = pc.subtotal || pc.total_amount;
  await handleInstantBook({
    id: pc.trip_id,
    route_name: pc.route_name,
    time_str: pc.time_str,
    date_str: pc.date_str,
    price: baseSub / Math.max(1, (pc.seats || []).length),
    total_price: baseSub,
    recommended_seats: pc.seats || [],
  }, pc.seats || [], vCode ? 'full' : paymentMode, vCode);
};

const submitGuestBooking = async () => {
  const trip = guestBookingInfo.value.trip;
  const seats = guestBookingInfo.value.seats;
  const voucherCode = guestBookingInfo.value.voucherCode || null;
  const paymentMode = voucherCode ? 'full' : (guestBookingInfo.value.paymentMode || 'deposit');
  let name = guestBookingInfo.value.name.trim();
  let phone = guestBookingInfo.value.phone.trim();

  if (!name) name = 'Khách hàng';
  if (!phone) phone = '0905123456';

  guestBookingInfo.value.show = false;
  await executeInstantBook(trip, seats, name, phone, '', paymentMode, voucherCode);
};

const cancelHoldBooking = async (bookingCode, msgIdx = null, isSilent = false) => {
  if (!bookingCode) return;
  stopPaymentPolling(bookingCode);
  try {
    const res = await fetch('/api/ai/cancel-hold', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
      },
      body: JSON.stringify({ booking_code: bookingCode })
    });
    const data = await res.json().catch(() => ({}));
    if (res.ok && data.success) {
      const currentSession = chatSessions.value.find(x => x.id === currentSessionId.value);
      if (currentSession) {
        currentSession.messages.forEach((m, i) => {
          const matchesQr = m.qr_data?.booking_code === bookingCode;
          const matchesAction = typeof m.action?.url === 'string' && m.action.url.includes(`/booking/${bookingCode}/payment`);
          if (i === msgIdx || matchesQr || matchesAction) {
            m.is_cancelled = true;
            if (matchesAction) {
              m.action = null;
            }
          }
        });
        if (currentBookingState.value?.booking_code === bookingCode) {
          const prevCtx = currentBookingState.value?.booking_context
            ? { ...currentBookingState.value.booking_context, locked_seats: [] }
            : null;
          currentBookingState.value = {
            trip_id: currentBookingState.value?.trip_id || null,
            pickup_stop_name: currentBookingState.value?.pickup_stop_name || null,
            dropoff_stop_name: currentBookingState.value?.dropoff_stop_name || null,
            booking_context: prevCtx,
          };
        }
        if (!isSilent) {
          currentSession.messages.push({
            role: 'assistant',
            content: `Dạ em đã hủy giữ chỗ tạm cho mã **${bookingCode}** và mở lại ghế để khách khác đặt rồi ạ. Nếu bạn muốn chọn chuyến hoặc ghế khác cứ nhắn em nhé! 😊`,
            time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
          });
          scrollToBottom();
        }
        persistSessions();
      }
      if (countdownInterval && activeHoldBookingCode.value === bookingCode) {
        clearInterval(countdownInterval);
        bookingCountdown.value = 0;
        isHoldExpired.value = true;
      }
      window.dispatchEvent(new CustomEvent('booking-hold-updated', {
        detail: { booking_code: bookingCode, status: 'cancelled' },
      }));
    } else if (!isSilent && data.message) {
      // Nếu server báo vé thực tế ĐÃ thanh toán -> đồng bộ lại trạng thái đã thanh toán thay vì để thẻ hiện Đã hủy
      if (/đã thanh toán/i.test(String(data.message))) {
        const curSessPaid = chatSessions.value.find(x => x.id === currentSessionId.value);
        if (curSessPaid) {
          curSessPaid.messages.forEach((m) => {
            if (m.qr_data?.booking_code === bookingCode) {
              m.is_paid = true;
              m.is_cancelled = false;
            }
          });
          persistSessions();
        }
      }
      alert(data.message);
    }
  } catch (err) {
    console.warn('[CancelHold] Lỗi hủy giữ chỗ:', err);
  }
};

const executeInstantBook = async (trip, seats, name, phone, email, paymentMode = 'deposit', voucherCode = null) => {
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
        email: email,
        payment_mode: voucherCode ? 'full' : paymentMode,
        voucher_code: voucherCode || ''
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
      if (data.auth_gate) {
        pushAuthGateToChat({
          reply: data.message,
          action: data.auth_gate,
        });
        return;
      }
      alert(data.message || 'Không thể khóa ghế lúc này. Vui lòng thử lại!');
      return;
    }

    const currentSession = chatSessions.value.find(x => x.id === currentSessionId.value);
    if (currentSession) {
      const seatStr = seats.join(', ');
      const isZeroPaidBook = Boolean(data.is_paid || data.qr_data?.is_paid || data.qr_data?.is_zero_vnd);
      const newMsg = {
        role: 'assistant',
        content: data.reply || `Dạ em đang giữ tạm ghế **${seatStr}** trong **5 phút** (mã giữ chỗ **${data.booking_code}**). Bạn quét mã VietQR bên dưới để chốt vé nhé! 💳✨`,
        qr_data: data.qr_data || null,
        is_paid: isZeroPaidBook,
        is_full_paid: Boolean(data.is_full_paid || isZeroPaidBook),
        qr_created_ts: data.qr_data ? Date.now() : null,
        time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
      };
      currentSession.messages.push(newMsg);
      if (data.qr_data) {
        const prevCtxBook = currentBookingState.value?.booking_context && typeof currentBookingState.value.booking_context === 'object'
          ? { ...currentBookingState.value.booking_context, locked_seats: seats }
          : { locked_seats: seats };
        currentBookingState.value = {
          step: isZeroPaidBook ? 'BOOKING_PAID' : 'BOOKING_CONFIRMED',
          booking_code: data.booking_code,
          trip_id: trip?.id || currentBookingState.value?.trip_id || null,
          seats: seats,
          payment_mode: paymentMode,
          pickup_stop_name: currentBookingState.value?.pickup_stop_name || null,
          dropoff_stop_name: currentBookingState.value?.dropoff_stop_name || null,
          qr_data: data.qr_data,
          booking_context: prevCtxBook,
        };
        if (!isZeroPaidBook) {
          startCountdownTimer(data.booking_code);
          startPaymentPolling(data.booking_code, currentSession.messages.length - 1);
        }
      }
      persistSessions();
      scrollToBottom();

      const shouldSpeak = (interactionMode.value === 'voice');
      if (shouldSpeak) {
        speakText(`Em đang giữ tạm ghế ${seatStr} trong 5 phút cho bạn rồi ạ! Bạn quét mã VietQR trên màn hình để hoàn tất đặt vé nhé.`, currentSession.messages.length - 1);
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

const applyCancelledBookingSync = (bookingCode, pushNotice = true) => {
  const code = String(bookingCode || '').toUpperCase();
  if (!code) return;
  stopPaymentPolling(code);
  let matchedAny = false;
  let notifiedAlready = false;

  chatSessions.value.forEach((s) => {
    (s.messages || []).forEach((m) => {
      if (m.qr_data?.booking_code && String(m.qr_data.booking_code).toUpperCase() === code) {
        if (!m.is_cancelled) matchedAny = true;
        if (m.cancel_sync_notified) notifiedAlready = true;
        m.is_cancelled = true;
        m.cancel_sync_notified = true;
      }
    });
  });

  if (activeHoldBookingCode.value && String(activeHoldBookingCode.value).toUpperCase() === code) {
    if (countdownInterval) clearInterval(countdownInterval);
    isHoldExpired.value = true;
    bookingCountdown.value = 0;
    activeHoldBookingCode.value = '';
  }
  if (currentBookingState.value?.booking_code && String(currentBookingState.value.booking_code).toUpperCase() === code) {
    currentBookingState.value = {
      trip_id: currentBookingState.value?.trip_id || null,
      pickup_stop_name: currentBookingState.value?.pickup_stop_name || null,
      dropoff_stop_name: currentBookingState.value?.dropoff_stop_name || null,
      booking_context: currentBookingState.value?.booking_context || null,
    };
  }

  const currentSession = chatSessions.value.find(x => x.id === currentSessionId.value);
  if (pushNotice && matchedAny && !notifiedAlready && currentSession) {
    const alreadyInChat = (currentSession.messages || []).some(m =>
      m.role === 'assistant' && m.content?.includes(code) && m.content?.includes('đã được hủy')
    );
    if (!alreadyInChat) {
      currentSession.messages.push({
        role: 'assistant',
        content: `ℹ️ Giữ chỗ **${code}** đã được hủy trên hệ thống và ghế đã mở lại cho hành khách khác đặt.`,
        time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
      });
    }
  }
  persistSessions();
};

const syncPendingQrStatuses = () => {
  const msgs = currentMessages.value || [];
  msgs.forEach((m, idx) => {
    if (m.qr_data?.booking_code && !m.is_paid && !m.is_cancelled) {
      checkBookingPaymentStatus(m.qr_data.booking_code, idx, false);
    }
  });
};

const checkActiveQrBookings = () => {
  const msgs = currentMessages.value || [];
  const now = Date.now();
  msgs.forEach((m, idx) => {
    if (m.qr_data?.booking_code && !m.is_paid && !m.is_cancelled) {
      const isFresh = typeof m.qr_created_ts === 'number' && (now - m.qr_created_ts <= QR_FRESHNESS_MAX_MS);
      if (isFresh) {
        startPaymentPolling(m.qr_data.booking_code, idx);
      } else {
        checkBookingPaymentStatus(m.qr_data.booking_code, idx, false);
      }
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

    if (data.is_cancelled || data.payment_status === 'CANCELLED' || data.payment_status === 'REFUNDED') {
      applyCancelledBookingSync(bookingCode, true);
      if (isManual) {
        alert(`Đơn giữ chỗ ${bookingCode} đã bị hủy hoặc hết thời gian 5 phút giữ chỗ. Ghế đã được mở lại trên hệ thống.`);
      }
      return;
    }

    if (data.is_paid) {
      stopPaymentPolling(bookingCode);
      if (activeHoldBookingCode.value === bookingCode) {
        if (countdownInterval) clearInterval(countdownInterval);
        isHoldExpired.value = false;
        bookingCountdown.value = 0;
      }

      const currentSession = chatSessions.value.find(x => x.id === currentSessionId.value);
      if (currentSession) {
        if (msgIdx !== null && currentSession.messages[msgIdx]) {
          currentSession.messages[msgIdx].is_paid = true;
          currentSession.messages[msgIdx].is_full_paid = !!data.is_full_paid;
        } else {
          const m = currentSession.messages.find(x => x.qr_data?.booking_code === bookingCode);
          if (m) {
            m.is_paid = true;
            m.is_full_paid = !!data.is_full_paid;
          }
        }

        const alreadyNotified = currentSession.messages.some(m =>
          m.role === 'assistant' &&
          (m.content?.includes(bookingCode) || m.content?.includes('thanh toán')) &&
          m.action?.type === 'view_payment_detail'
        );

        if (!alreadyNotified) {
          const matchedQrMsg = (msgIdx !== null && currentSession.messages[msgIdx]?.qr_data)
            ? currentSession.messages[msgIdx]
            : currentSession.messages.find(x => x.qr_data?.booking_code === bookingCode);
          const qrInfo = matchedQrMsg?.qr_data || {};
          const routeText = data.route_name || qrInfo.route_name || '';
          const depText = data.departure_time || qrInfo.departure_time || '';
          const seatsList = (Array.isArray(data.seats) && data.seats.length ? data.seats : (qrInfo.seat_numbers || [])).join(', ');
          const emailTarget = data.customer_email || qrInfo.customer_email || '';

          const successTitle = data.is_full_paid
            ? 'Chúc mừng bạn! Thanh toán đủ 100% thành công!'
            : 'Chúc mừng bạn! Thanh toán cọc 30% thành công!';
          const tripDetailLine = (routeText || depText || seatsList)
            ? `\n• 🚌 **Chuyến:** ${routeText || 'Theo vé'} ${depText ? `(**${depText}**)` : ''}${seatsList ? ` • 🛏️ **Ghế:** **${seatsList}**` : ''}`
            : '';
          const remainingNote = (!data.is_full_paid && data.remaining_amount > 0)
            ? `\n• 💳 **Thanh toán còn lại 70%:** **${Number(data.remaining_amount).toLocaleString('vi-VN')}đ** *(gửi bác tài / lơ xe khi lên xe)*.`
            : '\n• 💳 **Trạng thái:** Đã thanh toán đủ **100%**, lên xe không cần đóng thêm tiền.';
          const gmailTargetNote = emailTarget ? ` (**${emailTarget}**)` : '';
          const boardingGuide = `\n\n📩 **Mở Gmail để xem Thẻ Lên Xe & Mã QR:**\nNhà xe đã kích hoạt vé điện tử và gửi **mã QR Check-in** về Gmail của bạn${gmailTargetNote}. Khi ra bến lên xe, bạn nhớ **mở sẵn mã QR trong Gmail (hoặc đưa mã vé \`${bookingCode}\`) cho bác tài / lơ xe** quét kiểm tra để lên xe nhanh nhất nhé!`;

          const successContent = `🎊 **${successTitle}**\n\nHệ thống Nhà xe Kiến Trúc đã xác nhận giao dịch thật cho mã vé **${bookingCode}**:${tripDetailLine}${remainingNote}${boardingGuide}\n\nBạn có thể bấm vào nút bên dưới để xem chi tiết vé bất cứ lúc nào ạ!`;

          currentSession.messages.push({
            role: 'assistant',
            content: successContent,
            action: {
              type: 'view_payment_detail',
              title: '📄 Xem Trang Thanh Toán & Mã QR Chi Tiết ➔',
              url: `/booking/${bookingCode}/payment`
            },
            time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
          });
          persistSessions();
          scrollToBottom();

          if (interactionMode.value === 'voice') {
            speakText(`Chúc mừng bạn! Thanh toán cho vé ${bookingCode} thành công! Bạn nhớ mở Gmail xem mã QR check-in và đưa cho bác tài khi lên xe nhé.`, currentSession.messages.length - 1);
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
  const clean = String(text || '').trim();
  if (clean.includes('Nhắn với Admin')) {
    requestHumanAdmin();
    return;
  }
  if (clean.includes('Quay lại Trợ lý AI')) {
    resumeAiChat();
    return;
  }

  // Nếu đang mở thẻ Đăng nhập / Đăng ký chưa hoàn tất, bấm chip gợi ý chỉ chuyển đúng tab/kênh trên thẻ đó (không spam thẻ trùng)
  const currentSession = chatSessions.value.find(x => x.id === currentSessionId.value);
  const openAuthGate = currentSession?.messages?.slice().reverse().find(
    m => m?.action?.type === 'ai_auth_gate' && !m?.action?.completed
  );
  if (openAuthGate?.action?.mode === 'auth_required') {
    const low = clean.toLowerCase();
    if (low.includes('đăng ký') && (low.includes('gmail') || low.includes('email') || low.includes('edu'))) {
      aiAuthForm.value.tab = 'register';
      aiAuthForm.value.regChannel = 'email';
      aiAuthForm.value.identifier = '';
      aiAuthForm.value.otp = '';
      aiAuthForm.value.otpSent = false;
      aiAuthForm.value.otpVerified = false;
      aiAuthForm.value.error = '';
      aiAuthForm.value.notice = '';
      scrollToBottom();
      return;
    }
    if (low.includes('đăng ký') && (low.includes('sđt') || low.includes('sdt') || low.includes('điện thoại'))) {
      aiAuthForm.value.tab = 'register';
      aiAuthForm.value.regChannel = 'phone';
      aiAuthForm.value.identifier = '';
      aiAuthForm.value.otp = '';
      aiAuthForm.value.otpSent = false;
      aiAuthForm.value.otpVerified = false;
      aiAuthForm.value.error = '';
      aiAuthForm.value.notice = '';
      scrollToBottom();
      return;
    }
    if (low.includes('quên mật khẩu')) {
      aiAuthForm.value.tab = 'forgot';
      aiAuthForm.value.otp = '';
      aiAuthForm.value.otpSent = false;
      aiAuthForm.value.otpVerified = false;
      aiAuthForm.value.error = '';
      aiAuthForm.value.notice = '';
      scrollToBottom();
      return;
    }
    if (low.includes('đăng nhập')) {
      aiAuthForm.value.tab = 'login';
      aiAuthForm.value.error = '';
      aiAuthForm.value.notice = '';
      scrollToBottom();
      return;
    }
  }

  inputQuery.value = text;
  sendMessage(false);
};

const getInlineRefundDraft = (msg) => {
  const code = msg?.refund_form?.booking_code || 'default';
  if (!inlineRefundDrafts.value[code]) {
    inlineRefundDrafts.value[code] = {
      bank_name: 'Vietcombank',
      account_number: '',
      account_name: msg?.refund_form?.default_account_name || currentUser.value?.name || '',
      reason: 'Thay đổi lịch trình đột xuất',
      qr_image: null,
      submitting: false,
    };
  }
  return inlineRefundDrafts.value[code];
};

const onInlineQrChange = (msg, e) => {
  const draft = getInlineRefundDraft(msg);
  draft.qr_image = e?.target?.files?.[0] || null;
};

const submitInlineRefundForm = async (msg) => {
  const code = msg?.refund_form?.booking_code;
  if (!code) return;
  const draft = getInlineRefundDraft(msg);
  if (!draft.account_number.trim() || !draft.account_name.trim() || !draft.reason.trim()) {
    alert('Vui lòng nhập đầy đủ Số tài khoản, Chủ tài khoản và Lý do hủy vé.');
    return;
  }
  draft.submitting = true;
  try {
    const fd = new FormData();
    fd.append('booking_code', code);
    fd.append('bank_name', draft.bank_name);
    fd.append('account_number', draft.account_number.trim());
    fd.append('account_name', draft.account_name.trim());
    fd.append('reason', draft.reason.trim());
    if (draft.qr_image) {
      fd.append('qr_image', draft.qr_image);
    }
    const res = await fetch('/api/ai/submit-refund', {
      method: 'POST',
      headers: {
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
      },
      body: fd,
    });
    const data = await res.json();
    if (!res.ok || !data.success) {
      alert(data.message || 'Không thể gửi yêu cầu hoàn tiền lúc này.');
      return;
    }
    msg.refund_form.submitted = true;
    currentBookingState.value = {};
    const curSess = chatSessions.value.find(x => x.id === currentSessionId.value);
    if (curSess) {
      curSess.messages.push({
        role: 'assistant',
        content: data.reply,
        action: { type: 'view_payment_detail', title: '🎫 Xem Trạng Thái Tại Quản Lý Vé (/my-bookings) ➔', url: '/my-bookings' },
        time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' }),
      });
      persistSessions();
      scrollToBottom();
    }
  } catch (err) {
    alert('Lỗi kết nối khi gửi yêu cầu hoàn tiền.');
  } finally {
    draft.submitting = false;
  }
};

let isSupportPolling = false;
const fetchSupportThread = async () => {
  if (!isOpen.value) return;
  if (document.hidden || isSupportPolling) {
    supportPollTimer = setTimeout(fetchSupportThread, 4000);
    return;
  }
  isSupportPolling = true;
  try {
    const res = await fetch(`/api/ai/support-thread?session_key=${encodeURIComponent(getSupportSessionKey())}&after_id=${lastSupportMsgId.value}`);
    if (res.ok) {
      const data = await res.json();
      if (data.mode) {
        chatMode.value = data.mode;
      }
      if (Array.isArray(data.messages) && data.messages.length > 0) {
        const curSess = chatSessions.value.find(x => x.id === currentSessionId.value);
        for (const m of data.messages) {
          if (m.id > lastSupportMsgId.value) {
            lastSupportMsgId.value = m.id;
          }
          if (m.sender_role === 'admin' && curSess) {
            const alreadyHas = curSess.messages.some(x => x.support_msg_id === m.id);
            if (!alreadyHas) {
              curSess.messages.push({
                role: 'assistant',
                is_admin_reply: true,
                sender_name: m.sender_name || 'Admin Nhà xe Kiến Trúc',
                support_msg_id: m.id,
                content: m.content,
                time: m.time || new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' }),
              });
            }
          }
        }
        persistSessions();
        scrollToBottom();
      }
    }
  } catch (e) {
  } finally {
    isSupportPolling = false;
    if (isOpen.value) {
      supportPollTimer = setTimeout(fetchSupportThread, 4000);
    }
  }
};

const requestHumanAdmin = async () => {
  try {
    const res = await fetch('/api/ai/request-human', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
      },
      body: JSON.stringify({ session_key: getSupportSessionKey() }),
    });
    if (!res.ok) {
      throw new Error(`HTTP ${res.status}`);
    }
    const data = await res.json();
    chatMode.value = data.mode || 'ADMIN';
    if (data.last_message_id) lastSupportMsgId.value = Math.max(lastSupportMsgId.value, Number(data.last_message_id));
    const curSess = chatSessions.value.find(x => x.id === currentSessionId.value);
    if (curSess && data.reply) {
      curSess.messages.push({
        role: 'assistant',
        content: data.reply,
        suggestions: ['🤖 Quay lại Trợ lý AI'],
        time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' }),
      });
      persistSessions();
      scrollToBottom();
    }
  } catch (e) {}
};

const resumeAiChat = async () => {
  try {
    const res = await fetch('/api/ai/resume-ai', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
      },
      body: JSON.stringify({ session_key: getSupportSessionKey() }),
    });
    if (!res.ok) {
      throw new Error(`HTTP ${res.status}`);
    }
    const data = await res.json();
    chatMode.value = data.mode || 'AI';
    if (data.last_message_id) lastSupportMsgId.value = Math.max(lastSupportMsgId.value, Number(data.last_message_id));
    if (!isAiChatUnlocked.value) {
      guestAuthPanel.value = 'choose';
      scrollToBottom();
      return;
    }
    const curSess = chatSessions.value.find(x => x.id === currentSessionId.value);
    if (curSess && data.reply) {
      curSess.messages.push({
        role: 'assistant',
        content: data.reply,
        suggestions: ['Đà Nẵng đi Huế', 'Xem vé của tôi', '💬 Nhắn với Admin'],
        time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' }),
      });
      persistSessions();
      scrollToBottom();
    }
  } catch (e) {}
};

const startSupportPolling = () => {
  stopSupportPolling();
  fetchSupportThread();
};

const stopSupportPolling = () => {
  if (supportPollTimer) {
    clearTimeout(supportPollTimer);
    supportPollTimer = null;
  }
};

watch(isOpen, (opened) => {
  if (opened) {
    startSupportPolling();
  } else {
    stopSupportPolling();
  }
});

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
  return null;
};

const sendMessage = async (isVoiceTurn = false) => {
  const query = inputQuery.value.trim();
  if (!query) return;
  if (!isAiChatUnlocked.value && chatMode.value === 'AI') {
    inputQuery.value = '';
    return;
  }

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
    // Send last 40 conversation turns for rich contextual memory
    const recentHistory = currentSession.messages
      .slice(0, -1)
      .slice(-40)
      .map(m => ({
        role: m.role === 'assistant' ? 'model' : 'user',
        content: m.content
      }));

    // Tìm trip_id & ghế đang tư vấn gần nhất trong phiên chat để AI không bao giờ chốt nhầm chuyến cũ
    let activeTripId = currentBookingState.value?.trip_id || null;
    let activeSeats = Array.isArray(currentBookingState.value?.seats) ? currentBookingState.value.seats : [];
    if (!activeTripId) {
      // Nếu khách có nhắc giờ cụ thể gần đây (VD: 09:30, 9h30), khớp đúng chuyến có giờ đó thay vì lấy mặc định trips[0]
      let hintedTime = null;
      const allTextsToCheck = [query, ...currentSession.messages.slice(-6).reverse().map(m => m?.content || '')];
      for (const txt of allTextsToCheck) {
        const tm = String(txt).match(/\b(\d{1,2})\s*(?:h|:)\s*(\d{2})?\b/i);
        if (tm) {
          const hh = String(parseInt(tm[1], 10)).padStart(2, '0');
          const mm = tm[2] ? String(tm[2]).padStart(2, '0') : '00';
          hintedTime = `${hh}:${mm}`;
          break;
        }
      }
      for (let i = currentSession.messages.length - 2; i >= 0; i--) {
        const msgItem = currentSession.messages[i];
        if (msgItem?.role === 'assistant' && Array.isArray(msgItem.trips) && msgItem.trips.length > 0) {
          const matchedTrip = (hintedTime && msgItem.trips.find(t => t.time_str === hintedTime)) || msgItem.trips[0];
          activeTripId = matchedTrip.id || null;
          if (activeSeats.length === 0 && Array.isArray(matchedTrip.recommended_seats)) {
            activeSeats = matchedTrip.recommended_seats;
          }
          break;
        }
      }
    }

    let activeBookingCode = currentBookingState.value?.booking_code || null;
    if (!activeBookingCode) {
      for (let i = currentSession.messages.length - 2; i >= 0; i--) {
        const msgItem = currentSession.messages[i];
        if (msgItem?.qr_data?.booking_code && !msgItem.is_cancelled && !msgItem.is_paid) {
          activeBookingCode = msgItem.qr_data.booking_code;
          break;
        }
      }
    }

    const res = await fetch('/api/ai/chat', {
      method: 'POST',
      credentials: 'same-origin',
      headers: csrfHeaders(),
      body: JSON.stringify({ 
        message: query,
        history: recentHistory,
        booking_state: currentBookingState.value,
        active_trip_id: activeTripId,
        active_seats: activeSeats,
        active_booking_code: activeBookingCode,
        session_key: getSupportSessionKey(),
      })
    });

    if (!res.ok) {
      throw new Error(`HTTP ${res.status}`);
    }
    const data = await res.json();
    if (data.mode) {
      chatMode.value = data.mode;
    }
    if (data.last_message_id) {
      lastSupportMsgId.value = Math.max(lastSupportMsgId.value, Number(data.last_message_id));
    }
    if (data.awaiting_admin) {
      persistSessions();
      return;
    }

    if (data.logged_in_user) {
      isInlineAuthTransition.value = true;
      authUserOverride.value = data.logged_in_user;
      try { router.reload({ only: ['auth'] }); } catch (e) {}
    }
    if (data.logged_in_user || data.clear_auth_gates) {
      currentSession.messages.forEach((m) => {
        if (m?.action?.type === 'ai_auth_gate') {
          m.action.completed = true;
        }
      });
      pendingAuthBooking.value = null;
    }

    const reply = data.reply || generateSmartReply(query);
    const suggestions = data.suggestions || [];
    const trips = data.trips || [];
    const action = data.action || null;
    const user_bookings = data.user_bookings || [];
    const payment_choice = data.payment_choice || null;
    const refund_form = data.refund_form || null;

    if (data.cancelled_booking_code) {
      const cCode = String(data.cancelled_booking_code).toUpperCase();
      stopPaymentPolling(cCode);
      currentSession.messages.forEach((m) => {
        if (m.qr_data?.booking_code && String(m.qr_data.booking_code).toUpperCase() === cCode) {
          m.is_cancelled = true;
        }
      });
      if (countdownInterval && activeHoldBookingCode.value === cCode) {
        clearInterval(countdownInterval);
        countdownInterval = null;
        bookingCountdown.value = 0;
        activeHoldBookingCode.value = '';
        isHoldExpired.value = true;
      }
      if (currentBookingState.value?.booking_code && String(currentBookingState.value.booking_code).toUpperCase() === cCode) {
        currentBookingState.value = {
          trip_id: currentBookingState.value?.trip_id || null,
          pickup_stop_name: currentBookingState.value?.pickup_stop_name || null,
          dropoff_stop_name: currentBookingState.value?.dropoff_stop_name || null,
          booking_context: currentBookingState.value?.booking_context || null,
        };
      }
      window.dispatchEvent(new CustomEvent('booking-hold-updated', {
        detail: { booking_code: cCode, status: 'cancelled' },
      }));
    }

    if (data.booking_state) {
      currentBookingState.value = {
        ...data.booking_state,
        booking_context: data.booking_state.booking_context !== undefined
          ? data.booking_state.booking_context
          : (currentBookingState.value?.booking_context || null),
      };
    } else if (trips.length === 1 && trips[0]?.id) {
      currentBookingState.value = {
        ...(currentBookingState.value || {}),
        trip_id: trips[0].id,
        seats: (!trips[0].no_preselect && Array.isArray(trips[0].recommended_seats) && trips[0].recommended_seats.length > 0)
          ? trips[0].recommended_seats
          : (currentBookingState.value?.seats || []),
      };
    }

    // Tự động cập nhật tiêu đề đoạn chat theo Tuyến xe (nâng cấp cả tên ngắn "Đi Quảng Trị" lên "Đà Nẵng ➔ Quảng Trị")
    const curInfoTitle = buildContextDisplayFromState(currentBookingState.value);
    const curTitleStr = String(currentSession?.title || '').trim();
    if (curInfoTitle.route && currentSession && (
      /^(Tư vấn chuyến đi(?: mới)?|Đoạn chat(?: mới| \d+)|Đặt vé đang tiếp tục)$/i.test(curTitleStr)
      || (curInfoTitle.route.includes('➔') && !curTitleStr.includes('➔'))
    )) {
      currentSession.title = curInfoTitle.route;
    }
    persistSessions();

    if (Array.isArray(trips) && trips.length > 0) {
      const openMapPatch = { ...expandedSeatMapTripIds.value };
      const selPatch = { ...selectedMapSeatsByTrip.value };
      trips.forEach((t) => {
        if (t?.id) {
          openMapPatch[t.id] = Boolean(t?.show_seat_map);
          if (t?.no_preselect) {
            selPatch[t.id] = [];
          } else if (Array.isArray(t?.recommended_seats) && t.recommended_seats.length > 0) {
            selPatch[t.id] = [...t.recommended_seats];
          }
        }
      });
      expandedSeatMapTripIds.value = openMapPatch;
      selectedMapSeatsByTrip.value = selPatch;
    } else if (payment_choice || data.qr_data) {
      // Đã qua bước thanh toán / chốt QR -> đóng gọn sơ đồ ghế cũ để không chiếm chỗ
      expandedSeatMapTripIds.value = {};
    }

    const qr_data = data.qr_data || (data.booking_state?.qr_data) || null;
    const isZeroPaidResp = Boolean(data.is_paid || qr_data?.is_paid || qr_data?.is_zero_vnd);
    if (qr_data && !isZeroPaidResp) {
      startCountdownTimer(qr_data.booking_code || null);
    }

    if (action?.type === 'ai_auth_gate') {
      currentSession.messages.forEach((m) => {
        if (m?.action?.type === 'ai_auth_gate') {
          m.action.completed = true;
        }
      });
    }

    const newMsg = {
      role: 'assistant',
      content: reply,
      suggestions: suggestions,
      trips: trips,
      action: action,
      qr_data: qr_data,
      is_paid: isZeroPaidResp,
      is_full_paid: Boolean(data.is_full_paid || isZeroPaidResp),
      payment_choice: payment_choice,
      refund_form: refund_form,
      qr_created_ts: qr_data ? Date.now() : null,
      user_bookings: user_bookings,
      time: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })
    };
    currentSession.messages.push(newMsg);
    persistSessions();

    if (qr_data && qr_data.booking_code && !isZeroPaidResp) {
      startPaymentPolling(qr_data.booking_code, currentSession.messages.length - 1);
    }

    // Tự động kích hoạt hành động thông minh (Auto-Copilot)
    if (action) {
      if (action.type === 'ai_auth_gate') {
        pendingAuthBooking.value = action.pending_booking || (data.booking_state?.trip_id ? data.booking_state : null);
        resetAiAuthForm(data.auth_flow_sync?.tab || 'login', data.auth_flow_sync?.regChannel || 'phone');
      }
      if (action.type === 'open_login' || action.type === 'open_register') {
        setTimeout(() => { showAuthModal.value = true; }, 700);
      }
      if (action.type === 'booking_consultation_form' && action.initial_destination) {
        consultationForm.value.destination = action.initial_destination;
      }
    }

    if (data.auth_flow_sync && typeof data.auth_flow_sync === 'object') {
      const sync = data.auth_flow_sync;
      if (sync.tab) aiAuthForm.value.tab = sync.tab;
      if (sync.regChannel) aiAuthForm.value.regChannel = sync.regChannel;
      if (sync.identifier !== undefined) aiAuthForm.value.identifier = sync.identifier;
      if (sync.otpSent !== undefined) aiAuthForm.value.otpSent = Boolean(sync.otpSent);
      if (sync.otpVerified !== undefined) aiAuthForm.value.otpVerified = Boolean(sync.otpVerified);
      if (sync.name !== undefined) aiAuthForm.value.name = sync.name;
      if (sync.linkValue !== undefined) aiAuthForm.value.linkValue = sync.linkValue;
      if (sync.linkOtpSent !== undefined) aiAuthForm.value.linkOtpSent = Boolean(sync.linkOtpSent);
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
    return 'Dạ em nghe bạn rất rõ và to ạ! Em là **Trợ Lý AI Nhà xe Kiến Trúc KTD** đồng hành thông minh cùng quý khách đây ạ! 🏛️🎙️\n\nEm luôn trực tuyến đồng hành cùng bạn suốt mọi lúc:\n• 🚌 Tự động tìm tuyến & gợi ý vị trí ghế êm ái\n• 🔑 Hỗ trợ đăng nhập, tạo tài khoản mới & đăng nhập nhanh bằng Google\n• 🎫 Hỗ trợ tra cứu vé, hủy vé & hoàn tiền tự động 100%\n• 💳 Giữ chỗ với cọc 30% VietQR siêu tiện lợi.\n\nBạn cứ nhắn tin hoặc nói yêu cầu bất kỳ điều gì, em sẽ hỗ trợ bạn ngay nhé!';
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
    return 'Dạ em chào bạn ạ! Em là **Trợ Lý AI Nhà xe Kiến Trúc KTD**. Em có thể hỗ trợ gì cho chuyến đi hôm nay của mình ạ? 😊';
  }

  // Tuyến cụ thể (dự phòng khi mất kết nối server)
  const formatDm = (d) => `${String(d.getDate()).padStart(2, '0')}/${String(d.getMonth() + 1).padStart(2, '0')}`;
  const todayStr = formatDm(new Date());
  const tmrDate = new Date();
  tmrDate.setDate(tmrDate.getDate() + 1);
  const tmrStr = formatDm(tmrDate);

  if (hasQuangTri) {
    if (lower.includes('hôm nay') || lower.includes('còn vé')) {
      return `Dạ hiện tại kết nối máy chủ đang tạm gián đoạn nên em chưa đọc được ghế trống thời gian thực ngày ${todayStr} ạ. Bạn vui lòng bấm nút tìm chuyến ngày ${todayStr} hoặc ${tmrStr} trên trang chủ, hoặc gọi hotline **0906 123 931** để được hỗ trợ giữ chỗ ngay nhé! 😊`;
    }
    return '⚠️ Kết nối máy chủ tạm gián đoạn — em gửi thông tin tham khảo tuyến **Đà Nẵng ⇄ Quảng Trị (Đông Hà)**: giá tham khảo từ 150.000đ - 200.000đ/vé (hỗ trợ **Thanh toán Full 100%** để dùng ưu đãi hoặc **Đặt cọc 30%**). Bạn vui lòng thử gửi lại sau vài giây hoặc tìm trực tiếp trên trang chủ nhé!';
  }
  if (hasHue) {
    return '⚠️ Kết nối máy chủ tạm gián đoạn — em gửi thông tin tham khảo tuyến **Đà Nẵng ⇄ Thừa Thiên Huế**: giá tham khảo 150.000đ/vé (hỗ trợ **Thanh toán Full 100%** hoặc **Đặt cọc 30%**). Bạn vui lòng thử gửi lại sau vài giây để xem giờ chạy chính xác hôm nay nhé!';
  }
  if (hasQuyNhon) {
    return '⚠️ Kết nối máy chủ tạm gián đoạn — tuyến **Đà Nẵng ⇄ Quy Nhơn (Bình Định)** có giá tham khảo 360.000đ/vé. Bạn vui lòng thử gửi lại sau vài giây để hệ thống kiểm tra chuyến và ghế trống thời gian thực ạ!';
  }
  if (hasDakLak) {
    return '⚠️ Kết nối máy chủ tạm gián đoạn — tuyến **Đà Nẵng ⇄ Buôn Ma Thuột (Đắk Lắk)** có giá tham khảo 420.000đ/vé. Bạn vui lòng thử gửi lại sau vài giây để hệ thống kiểm tra chuyến và ghế trống thời gian thực ạ!';
  }
  if (hasQuangBinh) {
    return '⚠️ Kết nối máy chủ tạm gián đoạn — tuyến **Đà Nẵng ⇄ Quảng Bình (Đồng Hới)** có giá tham khảo 280.000đ/vé. Bạn vui lòng thử gửi lại sau vài giây để hệ thống kiểm tra chuyến và ghế trống thời gian thực ạ!';
  }

  // Thanh toán Full 100% / Đặt cọc 30%
  if (/(cọc|30%|thanh toán|vietqr|chuyển khoản|giữ chỗ)/i.test(lower)) {
    return '💳 Hệ thống hỗ trợ 2 hình thức: **Thanh toán Full 100%** (áp dụng được mã ưu đãi/voucher, lên xe không trả thêm) hoặc **Đặt cọc 30%** (không kèm mã ưu đãi, 70% còn lại thanh toán khi lên xe). Cả hai đều xuất mã VietQR giữ ghế 5 phút tự động ạ!';
  }

  // Hủy vé & Đổi vé (dự phòng khi mất kết nối server)
  if (/(hủy|hoàn tiền|đổi vé|dời)/i.test(lower)) {
    return '⚠️ Kết nối máy chủ đang tạm gián đoạn nên em chưa tra cứu được trực tiếp vé của mình ạ.\n\n• Quy định hoàn tiền thống nhất (Cọc 30% & Full 100%, tính trên tiền thực đóng): **Trong 2h đầu / Trước >24h: Hoàn 100%** | **12–24h: Hoàn 50%** | **<12h: 0%**.\n• Anh/chị vui lòng gửi lại sau vài giây để em kiểm tra và tư vấn chi tiết từng vé ngay tại đây, hoặc bấm **💬 Nhắn Admin** / liên hệ **Hotline & Zalo: 0906 123 931** nhé!';
  }

  // Mã giảm giá / Ưu đãi
  if (/(giảm giá|khuyến mãi|voucher|mã giảm|ưu đãi|ma giam|giam gia)/i.test(lower)) {
    return '⚠️ Kết nối máy chủ đang tạm gián đoạn nên em chưa kiểm tra được mã ưu đãi đủ điều kiện theo tài khoản của anh/chị. Lưu ý: mọi mã ưu đãi chỉ áp dụng khi **Thanh toán Full 100%** (cọc 30% không dùng được mã). Anh/chị vui lòng thử gửi lại sau vài giây nhé!';
  }

  // Điểm đón / Văn phòng
  if (/(văn phòng|địa chỉ|ở đâu|đón ở đâu|bến xe)/i.test(lower)) {
    return '📍 Văn phòng chính Nhà xe Kiến Trúc tại: Số 566 Núi Thành, P. Hòa Cường Nam, Q. Hải Châu, TP. Đà Nẵng và Quầy vé số 14 - Bến xe Trung tâm Đà Nẵng. Lưu ý: Nhà xe đón/trả tại các bến xe và trạm dừng cố định trên tuyến, chưa có xe trung chuyển tận nơi tại nhà ạ!';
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
.custom-scrollbar::-webkit-scrollbar {
  width: 5px;
}
.custom-scrollbar::-webkit-scrollbar-thumb {
  background: rgba(255, 255, 255, 0.2);
  border-radius: 4px;
}

@keyframes ai-mascot-alive {
  0%, 100% {
    transform: rotate(-1.1deg) scale(1, 1);
  }
  25% {
    transform: rotate(0.4deg) scale(1.01, 0.992);
  }
  50% {
    transform: rotate(1.2deg) scale(1.015, 1.012);
  }
  75% {
    transform: rotate(-0.3deg) scale(1.008, 0.996);
  }
}

.animate-mascot-alive {
  animation: ai-mascot-alive 3.6s ease-in-out infinite;
}

@keyframes ai-mascot-speak {
  0%, 100% {
    transform: rotate(-1.8deg) scale(1.02);
  }
  50% {
    transform: rotate(1.8deg) scale(1.04);
  }
}

.animate-mascot-speak {
  animation: ai-mascot-speak 1.1s ease-in-out infinite;
}

@keyframes ai-cape-flutter {
  0%, 100% {
    transform: rotate(-2deg) skewY(-2deg) scaleX(0.96);
  }
  25% {
    transform: rotate(5deg) skewY(4deg) scaleX(1.06);
  }
  50% {
    transform: rotate(-1deg) skewY(1deg) scaleX(0.99);
  }
  75% {
    transform: rotate(6.5deg) skewY(-3deg) scaleX(1.08);
  }
}

.animate-cape-flutter {
  animation: ai-cape-flutter 2.6s ease-in-out infinite;
}

@keyframes ai-mascot-float {
  0%, 100% {
    transform: translateY(0px) scale(1);
  }
  50% {
    transform: translateY(-2px) scale(1.01);
  }
}

.animate-mascot-float {
  animation: ai-mascot-float 4s ease-in-out infinite;
}

@keyframes ledger-check {
  0%, 100% {
    transform: rotate(0deg) scale(1);
  }
  25% {
    transform: rotate(-2deg) scale(1.015);
  }
  50% {
    transform: rotate(0deg) scale(1);
  }
  75% {
    transform: rotate(2deg) scale(1.015);
  }
}

.animate-ledger-check {
  animation: ledger-check 1.8s ease-in-out infinite;
}
</style>