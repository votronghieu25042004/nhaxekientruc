<template>
  <div class="relative inline-block" ref="menuRef">
    <!-- ĐÃ ĐĂNG NHẬP: Nút tài khoản + Dropdown giống khách hàng -->
    <template v-if="authUser">
      <button
        type="button"
        @click.stop="isOpen = !isOpen"
        class="px-2.5 sm:px-3.5 py-1.5 sm:py-2 rounded-2xl font-bold text-[11px] sm:text-xs flex items-center gap-1.5 sm:gap-2 transition cursor-pointer shadow-xs active:scale-95"
        :class="buttonClass"
        title="Tài khoản & Đăng xuất"
      >
        <span class="w-5 h-5 sm:w-6 sm:h-6 rounded-full bg-white/25 flex items-center justify-center text-xs shrink-0">
          {{ portalIcon }}
        </span>
        <span class="max-w-[90px] sm:max-w-[140px] truncate font-black">
          {{ authUser.name }}
        </span>
        <svg
          class="w-3 h-3 opacity-80 transition-transform duration-150 shrink-0"
          :class="{ 'rotate-180': isOpen }"
          fill="none"
          stroke="currentColor"
          viewBox="0 0 24 24"
        >
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7" />
        </svg>
      </button>

      <!-- Dropdown Menu Tài khoản -->
      <div
        v-if="isOpen"
        class="absolute right-0 top-full mt-2 w-72 bg-white rounded-3xl shadow-2xl border border-slate-200 py-2.5 z-[80] text-slate-800 animate-in fade-in zoom-in-95 duration-150"
        @click.stop
      >
        <!-- Thẻ thông tin tài khoản -->
        <div class="mx-2.5 mb-2 p-3 rounded-2xl bg-gradient-to-br from-slate-50 to-rose-50/60 border border-slate-200/80 space-y-1">
          <div class="flex items-center justify-between gap-2">
            <span class="text-xs font-black text-slate-900 truncate">{{ authUser.name }}</span>
            <span class="px-2 py-0.5 rounded-md text-[10px] font-black uppercase bg-red-600 text-white shrink-0">
              {{ roleLabel }}
            </span>
          </div>
          <p class="text-[11px] text-slate-500 font-medium truncate">
            {{ authUser.email || authUser.phone || portalLabel }}
          </p>
        </div>

        <div class="px-4 py-1 text-[10px] font-black text-slate-400 uppercase tracking-wider border-b border-slate-100">
          Tài Khoản {{ portalLabel }}
        </div>

        <div class="py-1 text-xs">
          <button
            type="button"
            @click="openProfile('info')"
            class="w-full text-left flex items-center gap-3 px-4 py-2 font-bold text-slate-700 hover:bg-slate-50 hover:text-red-600 transition-colors cursor-pointer"
          >
            <span class="text-base">👤</span>
            <div>
              <p class="leading-none">Hồ Sơ Cá Nhân</p>
              <p class="text-[10px] text-slate-400 font-normal mt-0.5">Xem & chỉnh sửa họ tên</p>
            </div>
          </button>

          <button
            type="button"
            @click="openProfile('contact')"
            class="w-full text-left flex items-center gap-3 px-4 py-2 font-bold text-slate-700 hover:bg-slate-50 hover:text-red-600 transition-colors cursor-pointer"
          >
            <span class="text-base">✉️</span>
            <div>
              <p class="leading-none">Cập Nhật Gmail & SĐT</p>
              <p class="text-[10px] text-slate-400 font-normal mt-0.5">Thông tin liên hệ nhận thông báo</p>
            </div>
          </button>

          <button
            type="button"
            @click="openProfile('password')"
            class="w-full text-left flex items-center gap-3 px-4 py-2 font-bold text-slate-700 hover:bg-slate-50 hover:text-red-600 transition-colors cursor-pointer"
          >
            <span class="text-base">🔒</span>
            <div>
              <p class="leading-none">Đổi Mật Khẩu</p>
              <p class="text-[10px] text-slate-400 font-normal mt-0.5">Bảo mật tài khoản làm việc</p>
            </div>
          </button>

          <button
            type="button"
            @click="openAuthModal"
            class="w-full text-left flex items-center gap-3 px-4 py-2 font-bold text-slate-700 hover:bg-slate-50 hover:text-red-600 transition-colors cursor-pointer"
          >
            <span class="text-base">🔄</span>
            <div>
              <p class="leading-none">Đổi Tài Khoản Khác</p>
              <p class="text-[10px] text-slate-400 font-normal mt-0.5">Đăng nhập tài khoản khác ngay</p>
            </div>
          </button>

          <Link
            href="/"
            @click="isOpen = false"
            class="flex items-center gap-3 px-4 py-2 font-bold text-slate-700 hover:bg-slate-50 hover:text-red-600 transition-colors"
          >
            <span class="text-base">🌐</span>
            <span>Về Trang Chủ Khách Hàng</span>
          </Link>

          <button
            type="button"
            @click="handleLogout"
            class="w-full text-left flex items-center gap-3 px-4 py-2.5 font-black text-red-600 hover:bg-red-50 transition-colors cursor-pointer border-t border-slate-100 mt-1"
          >
            <span class="text-base">🚪</span>
            <span>Đăng Xuất Tài Khoản</span>
          </button>
        </div>
      </div>
    </template>

    <!-- CHƯA ĐĂNG NHẬP: Nút Đăng Nhập -->
    <template v-else>
      <button
        type="button"
        @click="openAuthModal"
        class="px-3 sm:px-4 py-1.5 sm:py-2 rounded-2xl font-black text-[11px] sm:text-xs flex items-center gap-1.5 transition cursor-pointer shadow-xs active:scale-95 whitespace-nowrap"
        :class="buttonClass"
      >
        <span>👤</span>
        <span>Đăng nhập</span>
      </button>
    </template>

    <!-- Modals dùng chung với khách hàng -->
    <AuthModal v-model="showAuthModal" />
    <ProfileModal
      v-if="authUser"
      v-model="showProfileModal"
      :user="authUser"
      :initial-tab="profileActiveTab"
    />
  </div>
</template>

<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import AuthModal from '@/Components/AuthModal.vue';
import ProfileModal from '@/Components/ProfileModal.vue';

const props = defineProps({
  portalLabel: { type: String, default: 'Nhân Viên' },
  portalIcon: { type: String, default: '👤' },
  buttonClass: {
    type: String,
    default: 'bg-white/15 hover:bg-white/25 text-white border border-white/25',
  },
});

const page = usePage();
const authUser = computed(() => page.props.auth?.user || null);

const roleLabel = computed(() => {
  const role = String(authUser.value?.role || '').toLowerCase();
  if (role === 'admin') return 'Admin';
  if (role === 'driver') return 'Tài Xế';
  if (role === 'conductor' || role === 'staff') return 'Lơ Xe';
  return 'Thành Viên';
});

const isOpen = ref(false);
const showAuthModal = ref(false);
const showProfileModal = ref(false);
const profileActiveTab = ref('info');
const menuRef = ref(null);

const openProfile = (tab = 'info') => {
  isOpen.value = false;
  profileActiveTab.value = tab;
  showProfileModal.value = true;
};

const openAuthModal = () => {
  isOpen.value = false;
  showAuthModal.value = true;
};

const handleLogout = () => {
  isOpen.value = false;
  try {
    localStorage.removeItem('bushub_saved_vouchers');
    localStorage.removeItem('saved_vouchers');
    localStorage.removeItem('nhaxekientruc_saved_vouchers');
    localStorage.removeItem('nhaxekientruc_read_notifs');
  } catch (e) {}
  router.post('/logout');
};

const handleClickOutside = (event) => {
  if (menuRef.value && !menuRef.value.contains(event.target)) {
    isOpen.value = false;
  }
};

onMounted(() => {
  document.addEventListener('click', handleClickOutside);
});

onUnmounted(() => {
  document.removeEventListener('click', handleClickOutside);
});
</script>
