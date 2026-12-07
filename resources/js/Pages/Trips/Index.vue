<template>
  <div class="min-h-screen bg-slate-50 flex flex-col font-sans pb-20 md:pb-0">
    <Navbar />

    <!-- 1. THANH TÌM KIẾM CHUYẾN XE CÓ AUTOCOMPLETE KHI GÕ ĐÀ NẴNG, HUẾ... -->
    <div class="bg-white border-b border-slate-200 py-2.5 sm:py-3.5 shadow-xs md:sticky md:top-16 z-30">
      <div class="max-w-7xl mx-auto px-3 sm:px-6">
        <!-- Khung tìm kiếm ngang Pill / Bo tròn -->
        <div class="bg-white border border-slate-300 hover:border-slate-400 rounded-2xl md:rounded-full shadow-sm p-1.5 md:p-2 flex flex-col md:flex-row items-stretch md:items-center gap-1.5 md:gap-0 transition-all">
          
          <!-- Box: TỪ (Có Autocomplete Suggestions) -->
          <div class="flex-1 flex items-center gap-3 px-4 py-2 border-b md:border-b-0 md:border-r border-slate-200 hover:bg-slate-50/80 rounded-xl md:rounded-l-full transition-colors relative">
            <div class="text-slate-700 flex-shrink-0">
              <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <path d="M8 6v6"></path>
                <path d="M15 6v6"></path>
                <path d="M2 12h19.6"></path>
                <path d="M18 18h3s.5-1.7.8-2.8c.1-.4.2-.8.2-1.2 0-3.3-2.7-6-6-6H7c-3.3 0-6 2.7-6 6 0 .4.1.8.2 1.2.3 1.1.8 2.8.8 2.8h3"></path>
                <circle cx="7" cy="18" r="2"></circle>
                <circle cx="16" cy="18" r="2"></circle>
              </svg>
            </div>
            <div class="flex-1 min-w-0">
              <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 leading-none">Từ</div>
              <input
                type="text"
                v-model="originInput"
                @focus="showOriginSuggest = true"
                @blur="hideOriginSuggestLater"
                @keydown.enter="executeSearch"
                placeholder="Chọn điểm đi (Hà Nội, Đà Nẵng...)"
                class="w-full bg-transparent text-slate-900 font-bold text-base sm:text-sm outline-none placeholder-slate-400 p-0 border-none focus:ring-0 truncate"
              />
            </div>
            <button
              v-if="originInput"
              @click="originInput = ''"
              type="button"
              class="text-slate-400 hover:text-slate-600 text-xs p-1"
            >
              ✕
            </button>

            <!-- Dropdown Gợi Ý Điểm Đi -->
            <div
              v-if="showOriginSuggest && filteredOriginSuggestions.length > 0"
              class="absolute left-0 right-0 top-full mt-2 bg-white rounded-2xl shadow-2xl border border-slate-200 py-2 z-50 max-h-56 overflow-y-auto animate-in fade-in duration-100"
            >
              <div class="px-3 py-1 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Địa điểm gợi ý</div>
              <button
                v-for="(item, idx) in filteredOriginSuggestions"
                :key="idx"
                type="button"
                @mousedown="selectOrigin(item.name)"
                class="w-full text-left px-3.5 py-2 hover:bg-red-50 text-xs font-semibold text-slate-800 hover:text-red-700 flex items-center justify-between transition-colors cursor-pointer"
              >
                <div class="flex items-center gap-2">
                  <span>📍</span>
                  <span class="font-bold">{{ item.name }}</span>
                </div>
                <span class="text-[10px] text-slate-400">{{ item.desc }}</span>
              </button>
            </div>
          </div>

          <!-- Nút Đảo Chiều Tròn Đen ở giữa ⇄ -->
          <div class="flex justify-center -my-2 md:my-0 md:-mx-3 z-10">
            <button
              type="button"
              @click="swapLocations"
              title="Đảo chiều điểm đi - đến"
              class="w-9 h-9 rounded-full bg-slate-800 hover:bg-slate-950 text-white flex items-center justify-center shadow-md hover:scale-105 active:scale-95 transition-all cursor-pointer border-2 border-white flex-shrink-0"
            >
              <svg class="w-4 h-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                <path d="m8 3 4 4-4 4"></path>
                <path d="M4 7h8"></path>
                <path d="m16 21-4-4 4-4"></path>
                <path d="M20 17h-8"></path>
              </svg>
            </button>
          </div>

          <!-- Box: ĐẾN (Có Autocomplete Suggestions) -->
          <div class="flex-1 flex items-center gap-3 px-4 py-2 border-b md:border-b-0 md:border-r border-slate-200 hover:bg-slate-50/80 rounded-xl transition-colors relative">
            <div class="text-slate-700 flex-shrink-0">
              <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                <rect width="16" height="16" x="4" y="3" rx="2"></rect>
                <path d="M4 11h16"></path>
                <path d="M8 15h.01"></path>
                <path d="M16 15h.01"></path>
                <path d="M6 19v2"></path>
                <path d="M18 19v2"></path>
              </svg>
            </div>
            <div class="flex-1 min-w-0">
              <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 leading-none">ĐẾN</div>
              <input
                type="text"
                v-model="destinationInput"
                @focus="showDestSuggest = true"
                @blur="hideDestSuggestLater"
                @keydown.enter="executeSearch"
                placeholder="Chọn điểm đến (Quảng Trị, Nam Định...)"
                class="w-full bg-transparent text-slate-900 font-bold text-base sm:text-sm outline-none placeholder-slate-400 p-0 border-none focus:ring-0 truncate"
              />
            </div>
            <button
              v-if="destinationInput"
              @click="destinationInput = ''"
              type="button"
              class="text-slate-400 hover:text-slate-600 text-xs p-1"
            >
              ✕
            </button>

            <!-- Dropdown Gợi Ý Điểm Đến -->
            <div
              v-if="showDestSuggest && filteredDestSuggestions.length > 0"
              class="absolute left-0 right-0 top-full mt-2 bg-white rounded-2xl shadow-2xl border border-slate-200 py-2 z-50 max-h-56 overflow-y-auto animate-in fade-in duration-100"
            >
              <div class="px-3 py-1 text-[10px] font-bold text-slate-400 uppercase tracking-wider">Địa điểm gợi ý</div>
              <button
                v-for="(item, idx) in filteredDestSuggestions"
                :key="idx"
                type="button"
                @mousedown="selectDest(item.name)"
                class="w-full text-left px-3.5 py-2 hover:bg-red-50 text-xs font-semibold text-slate-800 hover:text-red-700 flex items-center justify-between transition-colors cursor-pointer"
              >
                <div class="flex items-center gap-2">
                  <span>📍</span>
                  <span class="font-bold">{{ item.name }}</span>
                </div>
                <span class="text-[10px] text-slate-400">{{ item.desc }}</span>
              </button>
            </div>
          </div>

          <!-- Box: NGÀY KHỞI HÀNH (CÓ THỂ CLICK CHỌN MỞ LỊCH TRỰC TIẾP) -->
          <div
            @click="openTripDatePicker"
            class="flex-[1.2] flex items-center justify-between gap-3 px-4 py-2 hover:bg-slate-50/80 rounded-xl transition-colors relative cursor-pointer group"
          >
            <input
              ref="tripDatePicker"
              type="date"
              v-model="dateInput"
              @change="executeSearch"
              class="absolute inset-0 opacity-0 cursor-pointer w-full h-full z-10"
            />
            <div class="flex items-center gap-3 flex-1 min-w-0">
              <div class="text-slate-700 group-hover:text-red-600 flex-shrink-0 transition-colors">
                <svg class="w-6 h-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                  <rect width="18" height="18" x="3" y="4" rx="2" ry="2"></rect>
                  <line x1="16" x2="16" y1="2" y2="6"></line>
                  <line x1="8" x2="8" y1="2" y2="6"></line>
                  <line x1="3" x2="21" y1="10" y2="10"></line>
                </svg>
              </div>
              <div class="flex-1 min-w-0">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 leading-none">Ngày khởi hành</div>
                <div class="text-sm font-bold text-slate-900 flex items-center gap-1.5 mt-0.5">
                  <span>{{ formatSelectedDate(dateInput) }}</span>
                </div>
              </div>
            </div>

            <!-- 2 Pill Buttons: Hôm nay / Ngày mai (Chỉ hiện desktop vì mobile đã có thanh chọn ngày) -->
            <div class="hidden sm:flex items-center gap-1.5 flex-shrink-0">
              <button
                type="button"
                @click="setDateQuick('today')"
                class="px-2.5 py-1 text-xs font-bold rounded-full transition-all cursor-pointer"
                :class="isTodaySelected ? 'bg-slate-800 text-white' : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
              >
                Hôm nay
              </button>
              <button
                type="button"
                @click="setDateQuick('tomorrow')"
                class="px-2.5 py-1 text-xs font-bold rounded-full transition-all cursor-pointer"
                :class="isTomorrowSelected ? 'bg-[#dc2626] text-white' : 'bg-red-50 text-red-700 hover:bg-red-100'"
              >
                Ngày mai
              </button>
            </div>
          </div>

          <!-- Nút Tìm Kiếm Tròn Đỏ (Icon Kính lúp SVG Trắng - To rõ trên mobile) -->
          <div class="p-1 flex items-center justify-end w-full md:w-auto">
            <button
              type="button"
              @click="executeSearch"
              class="w-full md:w-11 md:h-11 min-h-[46px] md:min-h-0 rounded-2xl md:rounded-full bg-[#dc2626] hover:bg-[#b91c1c] active:scale-95 text-white flex items-center justify-center gap-2 shadow-md shadow-red-500/25 transition-all cursor-pointer flex-shrink-0 font-bold text-xs md:text-base px-4 md:px-0"
              title="Tìm chuyến xe"
            >
              <svg class="w-5 h-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                <circle cx="11" cy="11" r="8"></circle>
                <line x1="21" x2="16.65" y1="21" y2="16.65"></line>
              </svg>
              <span class="md:hidden">Tìm Chuyến Xe</span>
            </button>
          </div>
        </div>
      </div>
    </div>

    <!-- MAIN BODY: CỘT BỘ LỌC SIDEBAR (Ảnh 2) & DANH SÁCH CHUYẾN XE -->
    <main class="max-w-7xl mx-auto px-4 sm:px-6 py-6 flex-1 w-full">
      <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        
        <!-- Nút Bật Bộ Lọc Trên Mobile (< lg) Dạng Sticky Sang Trọng -->
        <div class="lg:hidden col-span-1 flex items-center justify-between p-2.5 bg-white rounded-2xl border border-slate-200/90 shadow-2xs mb-2 sticky top-[64px] z-20">
          <button
            type="button"
            @click="showMobileFilters = true"
            class="flex items-center gap-2 px-3.5 py-2 rounded-xl bg-slate-900 text-white text-xs font-black shadow-xs cursor-pointer active:scale-95 transition"
          >
            <span>🌪️ Bộ Lọc</span>
            <span v-if="activeFilterCount > 0" class="px-1.5 py-0.2 rounded-full bg-red-600 text-white text-[10px] font-black">
              {{ activeFilterCount }}
            </span>
          </button>
          <div class="flex items-center gap-1.5 text-xs font-bold text-slate-600">
            <span class="text-red-600 font-black font-mono">{{ filteredTrips.length }}</span> chuyến
          </div>
          <select
            v-model="sortBy"
            class="bg-slate-100 text-slate-800 text-xs font-bold px-2.5 py-1.5 rounded-xl border-none outline-none cursor-pointer"
          >
            <option value="scheduled_first">Xe chưa đi lên đầu</option>
            <option value="time_asc">Giờ đi sớm nhất</option>
            <option value="price_asc">Giá vé tăng dần</option>
            <option value="price_desc">Giá vé giảm dần</option>
          </select>
        </div>

        <!-- ============================================== -->
        <!-- CỘT TRÁI: SIDEBAR BỘ LỌC CHUẨN ẢNH 2 (Chỉ hiện desktop lg) -->
        <!-- ============================================== -->
        <aside 
          class="hidden lg:block lg:col-span-4 bg-white rounded-2xl border border-slate-200/90 shadow-sm p-4 sticky top-[156px] max-h-[calc(100vh-172px)] overflow-y-auto custom-scrollbar"
        >
          
          <!-- Header Bộ Lọc + Nút Bỏ Lọc -->
          <div class="flex items-center justify-between pb-3 border-b border-slate-100">
            <h2 class="text-base font-black text-slate-900 tracking-tight flex items-center gap-2">
              <span>Lọc</span>
              <span v-if="activeFilterCount > 0" class="w-5 h-5 rounded-full bg-red-600 text-white text-[10px] font-black flex items-center justify-center">
                {{ activeFilterCount }}
              </span>
            </h2>
            <button
              type="button"
              @click="resetAllFilters"
              class="text-xs font-bold text-red-600 hover:text-red-800 hover:underline cursor-pointer flex items-center gap-1"
            >
              <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"></path>
                <path d="M3 3v5h5"></path>
              </svg>
              <span>Bỏ lọc</span>
            </button>
          </div>

          <!-- Dãy Badge / Pill Filter Nhanh (100% tiêu chí có thật & hoạt động ngay) -->
          <div class="py-3 border-b border-slate-100 flex flex-wrap gap-1.5">
            <button
              type="button"
              @click="onlyBookable = !onlyBookable"
              class="px-2.5 py-1 rounded-lg border text-xs font-semibold flex items-center gap-1.5 transition-all cursor-pointer select-none"
              :class="onlyBookable ? 'bg-emerald-50 border-emerald-500 text-emerald-700 font-bold' : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50'"
            >
              <span>🎫 Còn vé đặt ngay</span>
            </button>

            <button
              type="button"
              @click="toggleDepTime('morning')"
              class="px-2.5 py-1 rounded-lg border text-xs font-semibold flex items-center gap-1.5 transition-all cursor-pointer select-none"
              :class="selectedDepTime === 'morning' ? 'bg-amber-50 border-amber-500 text-amber-800 font-bold' : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50'"
            >
              <span>🌅 Sáng (06:00 - 12:00)</span>
            </button>

            <button
              type="button"
              @click="toggleDepTime('afternoon')"
              class="px-2.5 py-1 rounded-lg border text-xs font-semibold flex items-center gap-1.5 transition-all cursor-pointer select-none"
              :class="selectedDepTime === 'afternoon' ? 'bg-orange-50 border-orange-500 text-orange-800 font-bold' : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50'"
            >
              <span>☀️ Chiều (12:00 - 18:00)</span>
            </button>

            <button
              type="button"
              @click="toggleDepTime('night')"
              class="px-2.5 py-1 rounded-lg border text-xs font-semibold flex items-center gap-1.5 transition-all cursor-pointer select-none"
              :class="selectedDepTime === 'night' ? 'bg-indigo-50 border-indigo-500 text-indigo-800 font-bold' : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50'"
            >
              <span>🌙 Tối (18:00 - 24:00)</span>
            </button>

            <button
              type="button"
              @click="openAccordion('busType')"
              class="px-2.5 py-1 rounded-lg border text-xs font-semibold flex items-center gap-1.5 transition-all cursor-pointer select-none"
              :class="(accordions.busType || selectedBusTypes.length > 0) ? 'bg-red-50 border-red-400 text-red-700 font-bold' : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50'"
            >
              <span>🚌 Loại xe</span>
            </button>

            <button
              type="button"
              @click="openAccordion('pickup')"
              class="px-2.5 py-1 rounded-lg border text-xs font-semibold flex items-center gap-1 transition-all cursor-pointer select-none"
              :class="(accordions.pickup || selectedPickupStops.length > 0) ? 'bg-indigo-50 border-indigo-400 text-indigo-700 font-bold' : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50'"
            >
              <span>📍 Điểm lên</span>
            </button>

            <button
              type="button"
              @click="openAccordion('dropoff')"
              class="px-2.5 py-1 rounded-lg border text-xs font-semibold flex items-center gap-1 transition-all cursor-pointer select-none"
              :class="(accordions.dropoff || selectedDropoffStops.length > 0) ? 'bg-indigo-50 border-indigo-400 text-indigo-700 font-bold' : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50'"
            >
              <span>🏁 Điểm xuống</span>
            </button>
          </div>

          <!-- CÁC ACCORDIONS NHÓM LỌC -->
          <div class="divide-y divide-slate-100 text-sm">
            
            <!-- 1. THỜI GIAN KHỞI HÀNH -->
            <div class="py-3">
              <button
                type="button"
                @click="accordions.depTime = !accordions.depTime"
                class="w-full flex items-center justify-between text-left font-bold text-slate-900 group cursor-pointer"
              >
                <span>Thời gian khởi hành</span>
                <svg
                  class="w-4 h-4 text-slate-400 transition-transform duration-200 group-hover:text-slate-700"
                  :class="accordions.depTime ? 'rotate-180' : ''"
                  viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                >
                  <path d="m6 9 6 6 6-6"></path>
                </svg>
              </button>

              <div v-show="accordions.depTime" class="mt-2.5 space-y-2 pl-1 animate-in fade-in duration-150">
                <label 
                  v-for="t in depTimeOptions" 
                  :key="t.id" 
                  @click.prevent="toggleDepTime(t.id)"
                  class="flex items-center gap-2 text-xs text-slate-700 hover:text-slate-950 cursor-pointer select-none"
                >
                  <input 
                    type="radio" 
                    name="single_dep_time"
                    :checked="selectedDepTime === t.id" 
                    class="rounded text-red-600 focus:ring-red-500 w-4 h-4 border-slate-300 cursor-pointer" 
                  />
                  <span :class="selectedDepTime === t.id ? 'font-bold text-red-600' : ''">{{ t.label }}</span>
                </label>
              </div>
            </div>

            <!-- 2. THỜI GIAN ĐẾN -->
            <div class="py-3">
              <button
                type="button"
                @click="accordions.arrTime = !accordions.arrTime"
                class="w-full flex items-center justify-between text-left font-bold text-slate-900 group cursor-pointer"
              >
                <span>Thời gian đến</span>
                <svg
                  class="w-4 h-4 text-slate-400 transition-transform duration-200 group-hover:text-slate-700"
                  :class="accordions.arrTime ? 'rotate-180' : ''"
                  viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                >
                  <path d="m6 9 6 6 6-6"></path>
                </svg>
              </button>

              <div v-show="accordions.arrTime" class="mt-2.5 space-y-2 pl-1 animate-in fade-in duration-150">
                <label v-for="t in arrTimeOptions" :key="t.id" class="flex items-center justify-between gap-2 text-xs text-slate-700 hover:text-slate-950 cursor-pointer select-none">
                  <span class="flex items-center gap-2">
                    <input type="checkbox" v-model="selectedArrTimes" :value="t.id" class="rounded text-red-600 focus:ring-red-500 w-4 h-4 border-slate-300" />
                    <span>{{ t.label }}</span>
                  </span>
                </label>
              </div>
            </div>

            <!-- 3. LOẠI XE THỰC TẾ TRÊN TUYẾN -->
            <div v-if="dynamicBusTypeOptions.length > 0" class="py-3">
              <button
                type="button"
                @click="accordions.busType = !accordions.busType"
                class="w-full flex items-center justify-between text-left font-bold text-slate-900 group cursor-pointer"
              >
                <span>Loại xe ({{ dynamicBusTypeOptions.length }})</span>
                <svg
                  class="w-4 h-4 text-slate-400 transition-transform duration-200 group-hover:text-slate-700"
                  :class="accordions.busType ? 'rotate-180' : ''"
                  viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                >
                  <path d="m6 9 6 6 6-6"></path>
                </svg>
              </button>

              <div v-show="accordions.busType" class="mt-2.5 space-y-2 pl-1 animate-in fade-in duration-150">
                <label v-for="bt in dynamicBusTypeOptions" :key="bt.value" class="flex items-center justify-between gap-2 text-xs text-slate-700 hover:text-slate-950 cursor-pointer select-none">
                  <span class="flex items-center gap-2 min-w-0">
                    <input type="checkbox" v-model="selectedBusTypes" :value="bt.value" class="rounded text-red-600 focus:ring-red-500 w-4 h-4 border-slate-300 shrink-0" />
                    <span class="truncate">{{ bt.label }}</span>
                  </span>
                  <span class="text-[10px] font-bold text-slate-400 shrink-0">({{ bt.count }})</span>
                </label>
              </div>
            </div>

            <!-- 4. MỨC GIÁ VÉ -->
            <div v-if="dynamicPriceOptions.length > 0" class="py-3">
              <button
                type="button"
                @click="accordions.price = !accordions.price"
                class="w-full flex items-center justify-between text-left font-bold text-slate-900 group cursor-pointer"
              >
                <span>Mức giá vé</span>
                <svg
                  class="w-4 h-4 text-slate-400 transition-transform duration-200 group-hover:text-slate-700"
                  :class="accordions.price ? 'rotate-180' : ''"
                  viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                >
                  <path d="m6 9 6 6 6-6"></path>
                </svg>
              </button>

              <div v-show="accordions.price" class="mt-2.5 space-y-2 pl-1 animate-in fade-in duration-150">
                <label v-for="pr in dynamicPriceOptions" :key="pr.id" class="flex items-center justify-between gap-2 text-xs text-slate-700 hover:text-slate-950 cursor-pointer select-none">
                  <span class="flex items-center gap-2">
                    <input type="checkbox" v-model="selectedPriceRanges" :value="pr.id" class="rounded text-red-600 focus:ring-red-500 w-4 h-4 border-slate-300" />
                    <span>{{ pr.label }}</span>
                  </span>
                  <span class="text-[10px] font-bold text-slate-400">({{ pr.count }})</span>
                </label>
              </div>
            </div>

            <!-- 5. ĐIỂM LÊN XE (LỌC ĐỘNG THEO ĐIỂM ĐI TÌM KIẾM) -->
            <div class="py-3">
              <button
                type="button"
                @click="accordions.pickup = !accordions.pickup"
                class="w-full flex items-center justify-between text-left font-bold text-slate-900 group cursor-pointer"
              >
                <div class="flex items-center gap-1.5">
                  <span>Điểm lên xe</span>
                  <span v-if="originInput" class="text-[10px] text-red-600 font-normal">({{ originInput }})</span>
                </div>
                <svg
                  class="w-4 h-4 text-slate-400 transition-transform duration-200 group-hover:text-slate-700"
                  :class="accordions.pickup ? 'rotate-180' : ''"
                  viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                >
                  <path d="m6 9 6 6 6-6"></path>
                </svg>
              </button>

              <div v-show="accordions.pickup" class="mt-2.5 space-y-2 pl-1 animate-in fade-in duration-150">
                <div v-if="dynamicPickupStops.length === 0" class="text-xs text-slate-400 italic">
                  Không có điểm lên phù hợp
                </div>
                <label v-for="st in dynamicPickupStops" :key="st" class="flex items-center gap-2 text-xs text-slate-700 hover:text-slate-950 cursor-pointer select-none">
                  <input type="checkbox" v-model="selectedPickupStops" :value="st" class="rounded text-red-600 focus:ring-red-500 w-4 h-4 border-slate-300" />
                  <span>{{ st }}</span>
                </label>
              </div>
            </div>

            <!-- 6. ĐIỂM XUỐNG XE (LỌC ĐỘNG THEO ĐIỂM ĐẾN TÌM KIẾM) -->
            <div class="py-3">
              <button
                type="button"
                @click="accordions.dropoff = !accordions.dropoff"
                class="w-full flex items-center justify-between text-left font-bold text-slate-900 group cursor-pointer"
              >
                <div class="flex items-center gap-1.5">
                  <span>Điểm xuống xe</span>
                  <span v-if="destinationInput" class="text-[10px] text-red-600 font-normal">({{ destinationInput }})</span>
                </div>
                <svg
                  class="w-4 h-4 text-slate-400 transition-transform duration-200 group-hover:text-slate-700"
                  :class="accordions.dropoff ? 'rotate-180' : ''"
                  viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                >
                  <path d="m6 9 6 6 6-6"></path>
                </svg>
              </button>

              <div v-show="accordions.dropoff" class="mt-2.5 space-y-2 pl-1 animate-in fade-in duration-150">
                <div v-if="dynamicDropoffStops.length === 0" class="text-xs text-slate-400 italic">
                  Không có điểm xuống phù hợp
                </div>
                <label v-for="st in dynamicDropoffStops" :key="st" class="flex items-center gap-2 text-xs text-slate-700 hover:text-slate-950 cursor-pointer select-none">
                  <input type="checkbox" v-model="selectedDropoffStops" :value="st" class="rounded text-red-600 focus:ring-red-500 w-4 h-4 border-slate-300" />
                  <span>{{ st }}</span>
                </label>
              </div>
            </div>

          </div>
        </aside>

        <!-- ============================================== -->
        <!-- CỘT PHẢI: DANH SÁCH CHUYẾN XE (8 cols) -->
        <!-- ============================================== -->
        <section class="lg:col-span-8 space-y-4 min-w-0">
          
          <!-- Date Tabs Switcher: Hôm nay, Ngày mai, Ngày kia, Chọn ngày khác -->
          <div class="bg-white p-3 sm:p-3.5 rounded-2xl border border-slate-200/90 shadow-2xs flex flex-wrap items-center justify-between gap-2.5">
            <div class="flex items-center gap-2 overflow-x-auto touch-pan-x scrollbar-none pb-0.5 w-full sm:w-auto">
              <button
                type="button"
                @click="setDateQuick('today')"
                :class="isTodaySelected ? 'bg-red-600 text-white font-black shadow-sm' : 'bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold'"
                class="px-3.5 sm:px-4 py-2 sm:py-2.5 rounded-xl text-xs flex items-center gap-1.5 transition cursor-pointer shrink-0 whitespace-nowrap"
              >
                <span>☀️ Hôm nay ({{ formatDayMonth(todayStr) }})</span>
              </button>

              <button
                type="button"
                @click="setDateQuick('tomorrow')"
                :class="isTomorrowSelected ? 'bg-red-600 text-white font-black shadow-sm' : 'bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold'"
                class="px-3.5 sm:px-4 py-2 sm:py-2.5 rounded-xl text-xs flex items-center gap-1.5 transition cursor-pointer shrink-0 whitespace-nowrap"
              >
                <span>📅 Ngày mai ({{ formatDayMonth(tomorrowStr) }})</span>
              </button>

              <button
                type="button"
                @click="setDateQuick('day_after')"
                :class="isDayAfterSelected ? 'bg-red-600 text-white font-black shadow-sm' : 'bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold'"
                class="px-3.5 sm:px-4 py-2 sm:py-2.5 rounded-xl text-xs flex items-center gap-1.5 transition cursor-pointer shrink-0 whitespace-nowrap"
              >
                <span>🗓️ Ngày kia ({{ formatDayMonth(dayAfterStr) }})</span>
              </button>
            </div>

            <div class="flex items-center gap-2 w-full sm:w-auto">
              <label class="text-xs font-bold text-slate-600 flex items-center justify-between sm:justify-start gap-2 cursor-pointer bg-slate-50 hover:bg-slate-100 px-3.5 py-2 rounded-xl border border-slate-200 shadow-2xs w-full sm:w-auto">
                <span>📆 Chọn ngày:</span>
                <input
                  type="date"
                  v-model="dateInput"
                  @change="executeSearch"
                  class="bg-transparent font-bold text-xs text-slate-900 outline-none cursor-pointer"
                />
              </label>
            </div>
          </div>

          <!-- Thanh Tiêu Đề Kết Quả & Bộ Sắp Xếp -->
          <div class="bg-white p-4 rounded-2xl border border-slate-200/90 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
              <h1 class="text-base sm:text-lg font-black text-slate-900">
                <span v-if="originInput || destinationInput">
                  Tuyến: {{ originInput || 'Tất cả' }} <span class="text-red-600">→</span> {{ destinationInput || 'Tất cả' }}
                </span>
                <span v-else>Chuyến xe ngày {{ formatSelectedDate(dateInput) }}</span>
              </h1>
              <p class="text-xs text-slate-500 mt-0.5">
                Tìm thấy <span class="font-bold text-red-600">{{ filteredTrips.length }} chuyến xe cố định</span> (Khởi hành từ Bến xe Đà Nẵng)
              </p>
            </div>

            <!-- Sắp xếp (Chỉ hiện trên desktop vì mobile đã tích hợp ở thanh lọc trên) -->
            <div class="hidden lg:flex items-center gap-2">
              <span class="text-xs font-semibold text-slate-500 whitespace-nowrap">Sắp xếp:</span>
              <select
                v-model="sortBy"
                class="bg-slate-50 hover:bg-slate-100 text-xs font-bold text-slate-800 rounded-xl px-3 py-2 border border-slate-200 outline-none focus:ring-2 focus:ring-red-500 cursor-pointer"
              >
                <option value="scheduled_first">Xe chưa đi lên đầu</option>
                <option value="time_asc">Giờ đi sớm nhất</option>
                <option value="price_asc">Giá vé tăng dần</option>
                <option value="price_desc">Giá vé giảm dần</option>
              </select>
            </div>
          </div>

          <!-- Empty State -->
          <div v-if="filteredTrips.length === 0" class="bg-white rounded-2xl border border-slate-200/90 p-12 text-center shadow-2xs">
            <div class="w-16 h-16 rounded-full bg-slate-100 text-slate-400 mx-auto flex items-center justify-center text-2xl mb-4">
              🔍
            </div>
            <h3 class="text-base font-bold text-slate-800">Không tìm thấy chuyến xe nào</h3>
            <p class="text-xs text-slate-500 mt-1 max-w-sm mx-auto">
              Không có chuyến xe nào khớp với điều kiện tìm kiếm. Vui lòng bấm bỏ lọc để xem toàn bộ danh sách.
            </p>
            <div class="mt-4">
              <button
                type="button"
                @click="resetAllFilters"
                class="px-5 py-2.5 bg-red-600 hover:bg-red-700 text-white font-bold text-xs rounded-xl shadow-md transition-all cursor-pointer"
              >
                Bỏ Lọc & Xem Tất Cả Chuyến Xe
              </button>
            </div>
          </div>

          <!-- Danh sách các Thẻ Chuyến Xe -->
          <div
            v-for="trip in filteredTrips"
            :key="trip.id"
            class="bg-white rounded-3xl border border-slate-200/90 hover:border-red-400 hover:-translate-y-0.5 hover:shadow-xl hover:shadow-rose-500/10 transition-all duration-300 p-4.5 sm:p-5 shadow-xs relative overflow-hidden group card-hover-sweep"
            :class="{ 'opacity-80 bg-slate-50/50': trip.status === 'RUNNING' || trip.status === 'COMPLETED' }"
          >
            <!-- Dải accent bên trái sáng lên khi hover -->
            <div class="absolute inset-y-4 left-0 w-1 rounded-r-full bg-red-600 scale-y-0 group-hover:scale-y-100 transition-transform duration-300 origin-center"></div>
            <!-- Đường viền chỉ trạng thái màu cam khi xe đang chạy -->
            <div
              v-if="trip.status === 'RUNNING'"
              class="absolute top-0 left-0 right-0 h-1 bg-gradient-to-r from-amber-500 via-orange-500 to-red-500"
            ></div>

            <!-- Hàng trên: Tuyến đường, Trạng thái & Biển số xe -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 border-b border-slate-100">
              <div>
                <div class="flex items-center gap-2 flex-wrap">
                  <h3 class="text-base font-black text-slate-900 group-hover:text-red-600 transition-colors">
                    {{ trip.route?.name || (trip.route?.origin + ' ⇄ ' + trip.route?.destination) }}
                  </h3>

                  <!-- Badge Trạng thái Đang Chạy -->
                  <span
                    v-if="trip.status === 'RUNNING'"
                    class="px-2.5 py-0.5 rounded-full text-[11px] font-black bg-orange-50 text-orange-700 border border-orange-200 flex items-center gap-1"
                  >
                    <span class="w-1.5 h-1.5 rounded-full bg-orange-600"></span>
                    <span>ĐÃ XUẤT BẾN • ĐANG CHẠY</span>
                  </span>

                  <!-- Badge Trạng thái Sắp chạy -->
                  <span
                    v-else-if="trip.status === 'SCHEDULED'"
                    class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-blue-50 text-blue-700 border border-blue-200"
                  >
                    Sắp khởi hành
                  </span>

                  <!-- Badge Đã hoàn tất -->
                  <span
                    v-else-if="trip.status === 'COMPLETED'"
                    class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600 border border-slate-200"
                  >
                    ✓ Đã hoàn thành
                  </span>

                  <!-- Loại xe -->
                  <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700 border border-slate-200">
                    {{ trip.bus?.bus_type || trip.bus?.model || 'VIP Giường Nằm' }}
                  </span>
                </div>

                <div class="text-xs text-slate-500 mt-1 flex items-center gap-2 flex-wrap">
                  <span>Biển số xe: <strong class="text-slate-900 font-mono bg-slate-100 px-1.5 py-0.5 rounded">{{ trip.bus?.license_plate || trip.bus?.plate_number || '43B-012.34' }}</strong></span>
                  <span>•</span>
                  <span>Bác tài: <strong class="text-slate-800">{{ trip.driver?.name || 'Bác tài nhaxekientruc' }}</strong> ({{ trip.driver?.phone || '0905.123.456' }})</span>
                </div>
              </div>

              <!-- Giá Vé & Cọc 30% -->
              <div class="text-left sm:text-right">
                <div class="text-xl font-black" :class="trip.status === 'RUNNING' ? 'text-slate-500' : 'text-red-600'">
                  {{ formatPrice(trip.price || trip.base_price || 140000) }}
                </div>
                <div class="text-[11px] font-bold text-emerald-600 mt-0.5">
                  Cọc linh hoạt 30% chỉ {{ formatPrice((trip.price || trip.base_price || 140000) * 0.3) }}
                </div>
              </div>
            </div>

            <!-- Hàng dưới: Lịch trình giờ chạy & Nút Đặt Vé -->
            <div class="pt-4 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
              
              <!-- Timeline điểm đón -> điểm trả -->
              <div class="flex items-center gap-4 flex-1">
                <div>
                  <div class="text-lg font-black text-slate-900">
                    {{ formatTime(trip.departure_time) }}
                  </div>
                  <div class="text-xs text-slate-500 font-bold truncate max-w-[120px]" :title="trip.route?.origin">
                    {{ trip.route?.origin || 'Điểm đón' }}
                  </div>
                </div>

                <div class="flex-1 min-w-[140px] max-w-[235px] flex flex-col items-center">
                  <span
                    v-if="trip.status === 'RUNNING' || trip.status === 'IN_TRANSIT'"
                    class="text-[10px] font-black text-orange-700 bg-orange-50 border border-orange-200 px-2.5 py-0.5 rounded-full flex items-center gap-1"
                  >
                    <span class="w-1.5 h-1.5 rounded-full bg-orange-500 animate-ping"></span>
                    <span>Đang lăn bánh</span>
                  </span>
                  <span
                    v-else
                    class="text-[10px] text-slate-600 font-bold bg-slate-100/90 px-2.5 py-0.5 rounded-full border border-slate-200/70"
                    :title="'Thời gian di chuyển thực tế (Đã tính ~1h dự phòng kẹt xe & nghỉ ngơi tại trạm dừng)'"
                  >
                    ⏱ {{ getTripDuration(trip) }}
                  </span>

                  <!-- Cung Đường Vòng Cung Cao Tốc + Xe Khách VIP Lướt Trên Sóng Đường -->
                  <div class="w-full h-10 mt-1 relative flex items-end justify-between px-1 overflow-hidden">
                    <!-- SVG Đường cong Parabol nối Điểm đi ➔ Điểm đến -->
                    <svg class="absolute inset-0 w-full h-full pointer-events-none" viewBox="0 0 220 38" preserveAspectRatio="none" fill="none">
                      <path
                        d="M 10 30 Q 110 2 210 30"
                        stroke="#E2E8F0"
                        stroke-width="2"
                        stroke-linecap="round"
                      />
                      <path
                        v-if="!isTripPast(trip) && trip.status !== 'COMPLETED' && trip.can_book !== false"
                        d="M 10 30 Q 110 2 210 30"
                        class="arc-flow-line"
                        stroke="url(#tripArcGrad)"
                        stroke-width="2.5"
                        stroke-dasharray="7 7"
                        stroke-linecap="round"
                      />
                      <defs>
                        <linearGradient id="tripArcGrad" x1="10" y1="30" x2="210" y2="30" gradientUnits="userSpaceOnUse">
                          <stop stop-color="#E11D48" />
                          <stop offset="0.5" stop-color="#F59E0B" />
                          <stop offset="1" stop-color="#10B981" />
                        </linearGradient>
                      </defs>
                    </svg>

                    <!-- Beacon Trạm Đi -->
                    <div class="relative z-10 w-3 h-3 rounded-full mb-1" :class="trip.status === 'RUNNING' || trip.status === 'IN_TRANSIT' ? 'bg-orange-500 ring-4 ring-orange-100' : 'bg-red-600 ring-4 ring-rose-100'"></div>

                    <!-- Xe khách VIP SVG lướt dọc đường cong hành trình (nếu còn mở bán) -->
                    <div
                      v-if="!isTripPast(trip) && trip.status !== 'COMPLETED' && trip.can_book !== false"
                      class="arc-coach-glide absolute pointer-events-none z-20 flex items-center"
                    >
                      <svg class="w-9 h-5 drop-shadow-sm" viewBox="0 0 46 22" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <rect x="2" y="3" width="35" height="13" rx="3.5" fill="#DC2626"/>
                        <rect x="2" y="11.5" width="35" height="2.8" fill="#991B1B"/>
                        <rect x="5" y="5.5" width="7" height="4.5" rx="1" fill="#E0F2FE"/>
                        <rect x="13.5" y="5.5" width="7" height="4.5" rx="1" fill="#E0F2FE"/>
                        <rect x="22" y="5.5" width="7" height="4.5" rx="1" fill="#E0F2FE"/>
                        <path d="M31 5.5H35C35.8 5.5 36.2 6.2 36.2 7.5V10H31V5.5Z" fill="#BAE6FD"/>
                        <ellipse cx="41.5" cy="11.5" rx="4.5" ry="2.8" fill="#FDE047" opacity="0.85"/>
                        <circle cx="10.5" cy="16.5" r="2.8" fill="#1E293B" stroke="#FFFFFF" stroke-width="1"/>
                        <circle cx="29" cy="16.5" r="2.8" fill="#1E293B" stroke="#FFFFFF" stroke-width="1"/>
                      </svg>
                    </div>

                    <!-- Beacon Trạm Đến -->
                    <div class="relative z-10 w-3 h-3 rounded-full bg-emerald-600 ring-4 ring-emerald-100 mb-1"></div>
                  </div>
                </div>

                <div>
                  <div class="text-lg font-black text-slate-900">
                    {{ formatTime(trip.arrival_time || trip.departure_time) }}
                  </div>
                  <div class="text-xs text-slate-500 font-bold truncate max-w-[120px]" :title="trip.route?.destination">
                    {{ trip.route?.destination || 'Điểm đến' }}
                  </div>
                </div>
              </div>

              <!-- Nút Đặt Vé / Khóa khi Xe Đang Chạy hoặc Đã Quá Giờ Khởi Hành -->
              <div>
                <!-- 1. Xe Đã Chạy hoặc Quá Giờ Khởi Hành: Khóa đặt vé -->
                <button
                  v-if="isTripPast(trip) || trip.status === 'RUNNING' || trip.status === 'COMPLETED' || trip.can_book === false"
                  type="button"
                  disabled
                  class="inline-block w-full sm:w-auto px-5 py-2.5 bg-slate-100 text-slate-400 font-bold text-xs uppercase tracking-wider rounded-xl border border-slate-200 text-center cursor-not-allowed select-none"
                >
                  ⚡ Xe Đã Chạy • Ngừng Đặt
                </button>

                <!-- 2. Xe Sắp Khởi Hành: Cho phép chọn ghế đặt vé -->
                <button
                  v-else
                  type="button"
                  @click="handleBookTrip(trip.id)"
                  class="btn-glass-shine relative overflow-hidden group/cta inline-flex items-center justify-center gap-1.5 w-full sm:w-auto px-6 py-3.5 bg-gradient-to-r from-red-600 via-rose-600 to-red-600 hover:from-red-700 hover:to-rose-700 active:scale-95 text-white font-black text-sm uppercase tracking-wider rounded-2xl shadow-lg shadow-red-500/30 text-center transition-all cursor-pointer"
                >
                  <span>Chọn Ghế &amp; Đặt Vé</span>
                  <span class="group-hover/cta:translate-x-1 transition-transform">➔</span>
                </button>
              </div>
            </div>
          </div>
        </section>

      </div>
    </main>

    <Footer />
    <AiChatModal />
    <AuthModal v-model="showAuthModal" />

    <!-- MOBILE FILTER BOTTOM SHEET DRAWER (Teleport to body) -->
    <Teleport to="body">
      <div v-if="showMobileFilters" class="fixed inset-0 z-[9999] overflow-hidden lg:hidden flex flex-col justify-end">
        <!-- Backdrop -->
        <div class="fixed inset-0 bg-black/60 backdrop-blur-xs transition-opacity animate-in fade-in" @click="showMobileFilters = false"></div>

        <!-- Sheet Modal Content -->
        <div class="relative bg-white w-full max-h-[85vh] rounded-t-3xl shadow-2xl flex flex-col z-10 animate-in slide-in-from-bottom duration-250">
          <!-- Header & Handle -->
          <div class="pt-3 pb-3 px-4 border-b border-slate-100 flex-shrink-0">
            <div class="w-12 h-1.5 rounded-full bg-slate-300 mx-auto mb-2.5"></div>
            <div class="flex items-center justify-between">
              <div class="flex items-center gap-2">
                <span class="text-base font-black text-slate-900">Bộ Lọc Tìm Kiếm</span>
                <span v-if="activeFilterCount > 0" class="px-2 py-0.5 rounded-full bg-red-600 text-white text-[10px] font-black font-mono">
                  {{ activeFilterCount }}
                </span>
              </div>
              <div class="flex items-center gap-2">
                <button
                  v-if="activeFilterCount > 0"
                  type="button"
                  @click="resetAllFilters"
                  class="text-xs font-bold text-red-600 hover:text-red-800 underline cursor-pointer"
                >
                  Bỏ lọc
                </button>
                <button
                  type="button"
                  @click="showMobileFilters = false"
                  class="w-8 h-8 rounded-full bg-slate-100 hover:bg-slate-200 text-slate-600 flex items-center justify-center font-bold text-sm cursor-pointer"
                >
                  ✕
                </button>
              </div>
            </div>
          </div>

          <!-- Body Filter Options -->
          <div class="p-4 overflow-y-auto space-y-4 flex-1 text-xs">
            <!-- Fast Filters (100% có thật & hoạt động) -->
            <div>
              <p class="text-[10px] font-black uppercase text-slate-400 tracking-wider mb-2">Lọc Nhanh</p>
              <div class="flex flex-wrap gap-1.5">
                <button
                  type="button"
                  @click="onlyBookable = !onlyBookable"
                  class="px-3 py-1.5 rounded-xl border text-xs font-semibold flex items-center gap-1.5 transition cursor-pointer"
                  :class="onlyBookable ? 'bg-emerald-50 border-emerald-500 text-emerald-700 font-bold' : 'bg-slate-50 border-slate-200 text-slate-700'"
                >
                  <span>🎫 Còn vé đặt ngay</span>
                </button>
                <button
                  type="button"
                  @click="toggleDepTime('morning')"
                  class="px-3 py-1.5 rounded-xl border text-xs font-semibold flex items-center gap-1.5 transition cursor-pointer"
                  :class="selectedDepTime === 'morning' ? 'bg-amber-50 border-amber-500 text-amber-800 font-bold' : 'bg-slate-50 border-slate-200 text-slate-700'"
                >
                  <span>🌅 Sáng (06:00 - 12:00)</span>
                </button>
                <button
                  type="button"
                  @click="toggleDepTime('afternoon')"
                  class="px-3 py-1.5 rounded-xl border text-xs font-semibold flex items-center gap-1.5 transition cursor-pointer"
                  :class="selectedDepTime === 'afternoon' ? 'bg-orange-50 border-orange-500 text-orange-800 font-bold' : 'bg-slate-50 border-slate-200 text-slate-700'"
                >
                  <span>☀️ Chiều (12:00 - 18:00)</span>
                </button>
                <button
                  type="button"
                  @click="toggleDepTime('night')"
                  class="px-3 py-1.5 rounded-xl border text-xs font-semibold flex items-center gap-1.5 transition cursor-pointer"
                  :class="selectedDepTime === 'night' ? 'bg-indigo-50 border-indigo-500 text-indigo-800 font-bold' : 'bg-slate-50 border-slate-200 text-slate-700'"
                >
                  <span>🌙 Tối (18:00 - 24:00)</span>
                </button>
              </div>
            </div>

            <!-- Giờ khởi hành -->
            <div class="pt-3 border-t border-slate-100">
              <p class="text-[10px] font-black uppercase text-slate-400 tracking-wider mb-2">Giờ Khởi Hành</p>
              <div class="grid grid-cols-2 gap-2">
                <button
                  v-for="t in depTimeOptions"
                  :key="'m-dep-' + t.id"
                  type="button"
                  @click="toggleDepTime(t.id)"
                  class="p-2.5 rounded-xl border text-left transition cursor-pointer"
                  :class="selectedDepTime === t.id ? 'bg-red-50 border-red-500 text-red-700 font-bold shadow-2xs' : 'bg-slate-50 border-slate-200 text-slate-700'"
                >
                  <div class="font-bold text-xs">{{ t.label }}</div>
                </button>
              </div>
            </div>

            <!-- Loại xe thực tế -->
            <div v-if="dynamicBusTypeOptions.length > 0" class="pt-3 border-t border-slate-100">
              <p class="text-[10px] font-black uppercase text-slate-400 tracking-wider mb-2">Loại Xe Thực Tế</p>
              <div class="space-y-2">
                <label v-for="bt in dynamicBusTypeOptions" :key="'m-bt-' + bt.value" class="flex items-center justify-between gap-2 text-xs text-slate-700 hover:text-slate-950 cursor-pointer select-none">
                  <span class="flex items-center gap-2.5">
                    <input type="checkbox" v-model="selectedBusTypes" :value="bt.value" class="rounded text-red-600 focus:ring-red-500 w-4 h-4 border-slate-300" />
                    <span>{{ bt.label }}</span>
                  </span>
                  <span class="text-[10px] text-slate-400 font-bold">({{ bt.count }})</span>
                </label>
              </div>
            </div>

            <!-- Mức giá vé -->
            <div v-if="dynamicPriceOptions.length > 0" class="pt-3 border-t border-slate-100">
              <p class="text-[10px] font-black uppercase text-slate-400 tracking-wider mb-2">Mức Giá Vé</p>
              <div class="space-y-2">
                <label v-for="pr in dynamicPriceOptions" :key="'m-pr-' + pr.id" class="flex items-center justify-between gap-2 text-xs text-slate-700 hover:text-slate-950 cursor-pointer select-none">
                  <span class="flex items-center gap-2.5">
                    <input type="checkbox" v-model="selectedPriceRanges" :value="pr.id" class="rounded text-red-600 focus:ring-red-500 w-4 h-4 border-slate-300" />
                    <span>{{ pr.label }}</span>
                  </span>
                  <span class="text-[10px] text-slate-400 font-bold">({{ pr.count }})</span>
                </label>
              </div>
            </div>

            <!-- Điểm đón -->
            <div v-if="dynamicPickupStops.length > 0" class="pt-3 border-t border-slate-100">
              <p class="text-[10px] font-black uppercase text-slate-400 tracking-wider mb-2">Điểm Đón</p>
              <div class="space-y-2 max-h-40 overflow-y-auto pr-1">
                <label v-for="st in dynamicPickupStops" :key="'m-pk-' + st" class="flex items-center gap-2.5 text-xs text-slate-700 hover:text-slate-950 cursor-pointer select-none">
                  <input type="checkbox" v-model="selectedPickupStops" :value="st" class="rounded text-red-600 focus:ring-red-500 w-4 h-4 border-slate-300" />
                  <span>{{ st }}</span>
                </label>
              </div>
            </div>

            <!-- Điểm trả -->
            <div v-if="dynamicDropoffStops.length > 0" class="pt-3 border-t border-slate-100">
              <p class="text-[10px] font-black uppercase text-slate-400 tracking-wider mb-2">Điểm Trả</p>
              <div class="space-y-2 max-h-40 overflow-y-auto pr-1">
                <label v-for="st in dynamicDropoffStops" :key="'m-dp-' + st" class="flex items-center gap-2.5 text-xs text-slate-700 hover:text-slate-950 cursor-pointer select-none">
                  <input type="checkbox" v-model="selectedDropoffStops" :value="st" class="rounded text-red-600 focus:ring-red-500 w-4 h-4 border-slate-300" />
                  <span>{{ st }}</span>
                </label>
              </div>
            </div>
          </div>

          <!-- Sticky Sheet Footer -->
          <div class="p-3.5 border-t border-slate-100 bg-white/95 backdrop-blur-sm flex items-center gap-3">
            <button
              type="button"
              @click="resetAllFilters"
              class="px-4 py-3 rounded-2xl border border-slate-200 text-slate-700 font-bold text-xs hover:bg-slate-50 transition cursor-pointer"
            >
              Xóa Lọc
            </button>
            <button
              type="button"
              @click="showMobileFilters = false"
              class="flex-1 py-3 rounded-2xl bg-gradient-to-r from-red-600 to-rose-600 text-white font-black text-xs shadow-md shadow-red-500/25 active:scale-98 transition flex items-center justify-center gap-2 cursor-pointer"
            >
              <span>Xem {{ filteredTrips.length }} Chuyến Xe</span>
              <span>➔</span>
            </button>
          </div>
        </div>
      </div>
    </Teleport>
  </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import Navbar from '@/Components/Navbar.vue';
import Footer from '@/Components/Footer.vue';
import AiChatModal from '@/Components/AiChatModal.vue';
import AuthModal from '@/Components/AuthModal.vue';

const page = usePage();
const showAuthModal = ref(false);

const handleBookTrip = (tripId) => {
  if (!page.props.auth?.user) {
    showAuthModal.value = true;
    return;
  }
  router.visit(`/trips/${tripId}`);
};


const tripDatePicker = ref(null);
const openTripDatePicker = () => {
  if (tripDatePicker.value) {
    try {
      tripDatePicker.value.showPicker();
    } catch (e) {
      tripDatePicker.value.focus();
    }
  }
};

const isTripPast = (trip) => {
  if (trip.can_book === false) return true;
  if (['COMPLETED', 'CLOSED', 'CANCELLED'].includes(trip.status)) return true;
  if (trip.status === 'RUNNING' || trip.status === 'IN_TRANSIT') return true;
  if (trip.status === 'BOARDING' || trip.status === 'OPEN_FOR_SALE' || trip.status === 'READY') {
    return false; // Chuyến mở bán hoặc đang đón khách luôn cho phép đặt
  }
  if (!trip.departure_time) return false;
  const depStr = trip.departure_time.replace(' ', 'T');
  const dep = new Date(depStr);
  const now = props.current_time ? new Date(props.current_time.replace(' ', 'T')) : new Date();
  return dep <= now;
};

const isBookableTrip = (trip) => {
  if (trip.can_book === false) return false;
  if (trip.is_expired === true) return false;
  if (['COMPLETED', 'CLOSED', 'CANCELLED', 'IN_TRANSIT'].includes(trip.status)) return false;
  if (trip.status === 'BOARDING') return true;
  if (isTripPast(trip)) return false;
  return true;
};

const getTripDuration = (trip) => {
  if (trip.departure_time && trip.arrival_time) {
    const dep = new Date(trip.departure_time);
    const arr = new Date(trip.arrival_time);
    const diffMs = arr.getTime() - dep.getTime();
    if (diffMs > 0) {
      const hours = Math.round((diffMs / (1000 * 60 * 60)) * 10) / 10;
      return `${hours}h di chuyển`;
    }
  }
  const est = parseFloat(trip.route?.estimated_hours || 3.5);
  return `${est}h di chuyển`;
};

const props = defineProps({
  trips: [Array, Object],
  routes: Array,
  filters: Object,
  current_time: String,
});

const baseDate = props.current_time ? new Date(props.current_time) : new Date();
const todayStr = baseDate.toISOString().split('T')[0];
const tomorrow = new Date(baseDate);
tomorrow.setDate(tomorrow.getDate() + 1);
const tomorrowStr = tomorrow.toISOString().split('T')[0];
const dayAfter = new Date(baseDate);
dayAfter.setDate(dayAfter.getDate() + 2);
const dayAfterStr = dayAfter.toISOString().split('T')[0];

const originInput = ref(props.filters?.origin || '');
const destinationInput = ref(props.filters?.destination || '');
const dateInput = ref(props.filters?.date || todayStr);
const sortBy = ref('scheduled_first');
const showMobileFilters = ref(false);

const isTodaySelected = computed(() => dateInput.value === todayStr);
const isTomorrowSelected = computed(() => dateInput.value === tomorrowStr);
const isDayAfterSelected = computed(() => dateInput.value === dayAfterStr);

// Autocomplete Suggestions
const showOriginSuggest = ref(false);
const showDestSuggest = ref(false);

const popularLocations = [
  { name: 'Đà Nẵng', desc: 'Bến xe TT Đà Nẵng, Cổng 4, Ngã Ba Huế' },
  { name: 'Thừa Thiên Huế', desc: 'Bến xe Phía Nam, An Cựu, Phú Bài' },
  { name: 'Quảng Trị', desc: 'Bến xe Đông Hà, Ngã Tư Sòng, TX Quảng Trị' },
  { name: 'Quảng Bình', desc: 'Đồng Hới, Lệ Thủy, Ba Đồn' },
  { name: 'Quy Nhơn', desc: 'Bình Định, Bến xe Quy Nhơn' },
  { name: 'Buôn Ma Thuột', desc: 'Đắk Lắk, BX Liên Tỉnh Đắk Lắk' },
  { name: 'Đà Lạt', desc: 'Lâm Đồng, BX Liên Tỉnh Đà Lạt' },
  { name: 'TP. Hồ Chí Minh', desc: 'BX Miền Đông Mới, BX Miền Tây' },
  { name: 'Cần Thơ', desc: 'Bến xe Cần Thơ, Ninh Kiều' },
  { name: 'Hà Nội', desc: 'Bến xe Giáp Bát, Mỹ Đình, Nước Ngầm' },
  { name: 'Nam Định', desc: 'Bến xe Nam Định, Cầu Đò Quan' },
];

const filteredOriginSuggestions = computed(() => {
  const q = originInput.value.toLowerCase().trim();
  if (!q) return popularLocations;
  return popularLocations.filter(loc => loc.name.toLowerCase().includes(q) || loc.desc.toLowerCase().includes(q));
});

const filteredDestSuggestions = computed(() => {
  const q = destinationInput.value.toLowerCase().trim();
  if (!q) return popularLocations;
  return popularLocations.filter(loc => loc.name.toLowerCase().includes(q) || loc.desc.toLowerCase().includes(q));
});

const selectOrigin = (name) => {
  originInput.value = name;
  showOriginSuggest.value = false;
  executeSearch();
};

const selectDest = (name) => {
  destinationInput.value = name;
  showDestSuggest.value = false;
  executeSearch();
};

const hideOriginSuggestLater = () => {
  setTimeout(() => { showOriginSuggest.value = false; }, 200);
};

const hideDestSuggestLater = () => {
  setTimeout(() => { showDestSuggest.value = false; }, 200);
};

const alertRunningTrip = () => {
  alert('⚠️ Chuyến xe này đã xuất bến và đang di chuyển trên đường. Hệ thống đã đóng cổng đặt vé trực tuyến cho chuyến này. Quý khách vui lòng chọn chuyến xe tiếp theo!');
};

// Accordions (Chỉ giữ các nhóm lọc có dữ liệu thật trong hệ thống)
const accordions = reactive({
  depTime: false,
  arrTime: false,
  busType: true,
  price: false,
  pickup: true,
  dropoff: true,
});

const openAccordion = (name) => { accordions[name] = true; };

const onlyBookable = ref(false);
const selectedDepTime = ref('');
const toggleDepTime = (typeId) => {
  selectedDepTime.value = selectedDepTime.value === typeId ? '' : typeId;
};

// Checkboxes
const selectedArrTimes = ref([]);
const selectedBusTypes = ref([]);
const selectedPriceRanges = ref([]);
const selectedPickupStops = ref([]);
const selectedDropoffStops = ref([]);

const depTimeOptions = [
  { id: 'early', label: 'Sáng sớm (00:00 - 06:00)' },
  { id: 'morning', label: 'Buổi sáng (06:00 - 12:00)' },
  { id: 'afternoon', label: 'Buổi chiều (12:00 - 18:00)' },
  { id: 'night', label: 'Buổi tối (18:00 - 24:00)' },
];

const arrTimeOptions = [
  { id: 'early', label: 'Sáng sớm (00:00 - 06:00)' },
  { id: 'morning', label: 'Buổi sáng (06:00 - 12:00)' },
  { id: 'afternoon', label: 'Buổi chiều (12:00 - 18:00)' },
  { id: 'night', label: 'Buổi tối (18:00 - 24:00)' },
];

const getHourBucket = (timeStr) => {
  if (!timeStr) return null;
  let hour = 0;
  if (typeof timeStr === 'string' && timeStr.length >= 13 && /^\d{4}-\d{2}-\d{2}/.test(timeStr)) {
    hour = parseInt(timeStr.substring(11, 13), 10);
  } else {
    hour = new Date(timeStr).getHours();
  }
  if (Number.isNaN(hour)) return null;
  if (hour >= 0 && hour < 6) return 'early';
  if (hour >= 6 && hour < 12) return 'morning';
  if (hour >= 12 && hour < 18) return 'afternoon';
  return 'night';
};

// Sinh danh sách Loại xe thật từ đúng các chuyến đang có trên hệ thống
const dynamicBusTypeOptions = computed(() => {
  const counts = new Map();
  rawTrips.value.forEach(t => {
    const label = String(t.bus?.bus_type || t.bus?.model || '').trim();
    if (!label) return;
    counts.set(label, (counts.get(label) || 0) + 1);
  });
  return Array.from(counts.entries()).map(([label, count]) => ({
    value: label,
    label,
    count,
  }));
});

// Sinh danh sách Mức giá thật từ các chuyến đang hiển thị
const dynamicPriceOptions = computed(() => {
  const buckets = [
    { id: 'under_200', label: 'Dưới 200.000đ', min: 0, max: 199999 },
    { id: '200_350', label: '200.000đ – 350.000đ', min: 200000, max: 350000 },
    { id: 'over_350', label: 'Trên 350.000đ', min: 350001, max: Number.MAX_SAFE_INTEGER },
  ];
  return buckets
    .map(b => ({
      ...b,
      count: rawTrips.value.filter(t => {
        const p = Number(t.price || t.base_price || 0);
        return p >= b.min && p <= b.max;
      }).length,
    }))
    .filter(b => b.count > 0);
});

const dynamicPickupStops = computed(() => {
  const stopsSet = new Set();
  const relevantTrips = rawTrips.value;
  
  // 1. Gather from trips on screen
  if (relevantTrips && relevantTrips.length > 0) {
    relevantTrips.forEach(t => {
      const stops = t.route?.stops || [];
      const count = stops.length;
      stops.forEach((s, idx) => {
        const order = s.stop_order || (idx + 1);
        const nameLower = (s.stop_name || '').toLowerCase();
        if ((order <= Math.max(2, Math.ceil(count / 2)) || nameLower.includes('đón')) && !nameLower.includes('trả khách')) {
          if (s.stop_name) stopsSet.add(s.stop_name.trim());
        }
      });
    });
  }
  
  // 2. If set is empty, gather from props.routes matching search
  if (stopsSet.size === 0 && props.routes && props.routes.length > 0) {
    const orig = (originInput.value || '').toLowerCase().trim();
    const dest = (destinationInput.value || '').toLowerCase().trim();
    const matchingRoutes = props.routes.filter(r => {
      const rOrig = (r.origin || '').toLowerCase();
      const rDest = (r.destination || '').toLowerCase();
      if (orig && !rOrig.includes(orig)) return false;
      if (dest && !rDest.includes(dest)) return false;
      return true;
    });
    const targetRoutes = matchingRoutes.length > 0 ? matchingRoutes : props.routes;
    targetRoutes.forEach(r => {
      const stops = r.stops || [];
      const count = stops.length;
      stops.forEach((s, idx) => {
        const order = s.stop_order || (idx + 1);
        const nameLower = (s.stop_name || '').toLowerCase();
        if ((order <= Math.max(2, Math.ceil(count / 2)) || nameLower.includes('đón')) && !nameLower.includes('trả khách')) {
          if (s.stop_name) stopsSet.add(s.stop_name.trim());
        }
      });
    });
  }
  
  return Array.from(stopsSet);
});

const dynamicDropoffStops = computed(() => {
  const stopsSet = new Set();
  const relevantTrips = rawTrips.value;
  
  if (relevantTrips && relevantTrips.length > 0) {
    relevantTrips.forEach(t => {
      const stops = t.route?.stops || [];
      const count = stops.length;
      stops.forEach((s, idx) => {
        const order = s.stop_order || (idx + 1);
        const nameLower = (s.stop_name || '').toLowerCase();
        if ((order > Math.floor(count / 2) || nameLower.includes('trả')) && idx > 0) {
          if (s.stop_name) stopsSet.add(s.stop_name.trim());
        }
      });
    });
  }
  
  if (stopsSet.size === 0 && props.routes && props.routes.length > 0) {
    const orig = (originInput.value || '').toLowerCase().trim();
    const dest = (destinationInput.value || '').toLowerCase().trim();
    const matchingRoutes = props.routes.filter(r => {
      const rOrig = (r.origin || '').toLowerCase();
      const rDest = (r.destination || '').toLowerCase();
      if (orig && !rOrig.includes(orig)) return false;
      if (dest && !rDest.includes(dest)) return false;
      return true;
    });
    const targetRoutes = matchingRoutes.length > 0 ? matchingRoutes : props.routes;
    targetRoutes.forEach(r => {
      const stops = r.stops || [];
      const count = stops.length;
      stops.forEach((s, idx) => {
        const order = s.stop_order || (idx + 1);
        const nameLower = (s.stop_name || '').toLowerCase();
        if ((order > Math.floor(count / 2) || nameLower.includes('trả')) && idx > 0) {
          if (s.stop_name) stopsSet.add(s.stop_name.trim());
        }
      });
    });
  }
  
  return Array.from(stopsSet);
});

const activeFilterCount = computed(() => {
  let count = 0;
  if (onlyBookable.value) count++;
  if (selectedDepTime.value) count++;
  count += selectedArrTimes.value.length;
  count += selectedBusTypes.value.length;
  count += selectedPriceRanges.value.length;
  count += selectedPickupStops.value.length;
  count += selectedDropoffStops.value.length;
  if (originInput.value) count++;
  if (destinationInput.value) count++;
  return count;
});

const setDateQuick = (type) => {
  if (type === 'today') { dateInput.value = todayStr; }
  else if (type === 'tomorrow') { dateInput.value = tomorrowStr; }
  else if (type === 'day_after') { dateInput.value = dayAfterStr; }
  executeSearch();
};

const formatDayMonth = (dateStr) => {
  if (!dateStr) return '';
  const parts = dateStr.split('-');
  return `${parts[2]}/${parts[1]}`;
};

const formatSelectedDate = (dateStr) => {
  if (!dateStr) return 'Chọn ngày';
  const d = new Date(dateStr);
  const day = String(d.getDate()).padStart(2, '0');
  const month = String(d.getMonth() + 1).padStart(2, '0');
  const year = d.getFullYear();
  const isToday = dateStr === todayStr;
  const isTom = dateStr === tomorrowStr;
  const isDayAft = dateStr === dayAfterStr;
  const tag = isToday ? '(Hôm nay)' : (isTom ? '(Ngày mai)' : (isDayAft ? '(Ngày kia)' : ''));
  return `${day}/${month}/${year} ${tag}`;
};

const swapLocations = () => {
  const temp = originInput.value;
  originInput.value = destinationInput.value;
  destinationInput.value = temp;
  executeSearch();
};

const rawTrips = computed(() => {
  if (Array.isArray(props.trips)) return props.trips;
  if (props.trips && Array.isArray(props.trips.data)) return props.trips.data;
  return [];
});

// SẮP XẾP XE CHƯA ĐI LÊN ĐẦU TIÊN, XE ĐANG ĐI HOẶC HOÀN THÀNH XUỐNG DƯỚI (THEO YÊU CẦU CỦA BẠN)
const filteredTrips = computed(() => {
  let list = [...rawTrips.value];

  if (onlyBookable.value) {
    list = list.filter(t => isBookableTrip(t));
  }

  if (selectedDepTime.value) {
    list = list.filter(t => getHourBucket(t.departure_time) === selectedDepTime.value);
  }

  if (selectedArrTimes.value.length > 0) {
    list = list.filter(t => selectedArrTimes.value.includes(getHourBucket(t.arrival_time || t.departure_time)));
  }

  if (selectedPickupStops.value.length > 0) {
    list = list.filter(t => {
      const stops = t.route?.stops || [];
      return stops.some(s => selectedPickupStops.value.includes((s.stop_name || '').trim()));
    });
  }

  if (selectedDropoffStops.value.length > 0) {
    list = list.filter(t => {
      const stops = t.route?.stops || [];
      return stops.some(s => selectedDropoffStops.value.includes((s.stop_name || '').trim()));
    });
  }

  if (selectedBusTypes.value.length > 0) {
    list = list.filter(t => {
      const type = String(t.bus?.bus_type || t.bus?.model || '').trim();
      return selectedBusTypes.value.includes(type);
    });
  }

  if (selectedPriceRanges.value.length > 0) {
    list = list.filter(t => {
      const price = Number(t.price || t.base_price || 0);
      return selectedPriceRanges.value.some(pid => {
        if (pid === 'under_200') return price < 200000;
        if (pid === '200_350') return price >= 200000 && price <= 350000;
        if (pid === 'over_350') return price > 350000;
        return true;
      });
    });
  }

  // THUẬT TOÁN ƯU TIÊN TUYỆT ĐỐI: Xe chưa đi & còn đặt vé được (isBookableTrip) LUÔN LÊN ĐẦU TIÊN
  list.sort((a, b) => {
    const bookableA = isBookableTrip(a);
    const bookableB = isBookableTrip(b);

    if (bookableA !== bookableB) {
      return bookableA ? -1 : 1; // Xe chưa chạy (bookable) luôn xếp trên xe đã chạy/ngừng đặt
    }

    // Nếu cùng nhóm (cùng chưa đi hoặc cùng đã đi): sắp xếp theo tiêu chí người dùng chọn
    if (sortBy.value === 'price_asc') {
      return (a.price || a.base_price || 0) - (b.price || b.base_price || 0);
    } else if (sortBy.value === 'price_desc') {
      return (b.price || b.base_price || 0) - (a.price || a.base_price || 0);
    } else {
      return new Date(a.departure_time) - new Date(b.departure_time);
    }
  });

  return list;
});

const executeSearch = () => {
  router.get('/trips', {
    origin: originInput.value.trim(),
    destination: destinationInput.value.trim(),
    date: dateInput.value,
  }, { preserveState: true, preserveScroll: true });
};

const resetAllFilters = () => {
  originInput.value = '';
  destinationInput.value = '';
  dateInput.value = todayStr;
  onlyBookable.value = false;
  selectedDepTime.value = '';
  selectedArrTimes.value = [];
  selectedBusTypes.value = [];
  selectedPriceRanges.value = [];
  selectedPickupStops.value = [];
  selectedDropoffStops.value = [];
  sortBy.value = 'scheduled_first';
  router.get('/trips');
};

const formatPrice = (val) => {
  return new Intl.NumberFormat('vi-VN', { style: 'currency', currency: 'VND' }).format(val || 0);
};

const formatTime = (timeStr) => {
  if (!timeStr) return '08:00';
  if (timeStr.length >= 16) {
    return timeStr.substring(11, 16);
  }
  return timeStr.substring(0, 5);
};
</script>

<style scoped>
.custom-scrollbar::-webkit-scrollbar { width: 5px; }
.custom-scrollbar::-webkit-scrollbar-track { background: #f8fafc; }
.custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }

/* Cung đường vòng cung có dòng chảy nét đứt + xe khách chạy theo quỹ đạo cong */
@keyframes arcDashFlow {
  0% { stroke-dashoffset: 28; }
  100% { stroke-dashoffset: 0; }
}
.arc-flow-line {
  animation: arcDashFlow 1.1s linear infinite;
}

@keyframes arcCoachFlight {
  0% { left: -24px; bottom: 2px; transform: rotate(-10deg) scale(0.9); opacity: 0; }
  15% { opacity: 1; }
  50% { left: calc(50% - 18px); bottom: 18px; transform: rotate(0deg) scale(1.06); opacity: 1; }
  85% { opacity: 1; }
  100% { left: calc(100% - 14px); bottom: 2px; transform: rotate(10deg) scale(0.9); opacity: 0; }
}
.arc-coach-glide {
  animation: arcCoachFlight 4.6s cubic-bezier(0.45, 0.05, 0.55, 0.95) infinite;
}
.group:hover .arc-coach-glide {
  animation-duration: 2.5s;
}

.card-hover-sweep::before {
  content: '';
  position: absolute;
  inset: 0;
  background: linear-gradient(110deg, transparent 35%, rgba(254, 226, 226, 0.32) 50%, transparent 65%);
  transform: translateX(-100%);
  pointer-events: none;
}
.card-hover-sweep:hover::before {
  transform: translateX(100%);
  transition: transform 0.8s ease;
}

.btn-glass-shine::after {
  content: '';
  position: absolute;
  top: 0;
  left: -120%;
  width: 45%;
  height: 100%;
  background: linear-gradient(90deg, transparent, rgba(255, 255, 255, 0.35), transparent);
  transform: skewX(-20deg);
  animation: tripCtaShine 4s infinite;
}
@keyframes tripCtaShine {
  0% { left: -120%; }
  22% { left: 180%; }
  100% { left: 180%; }
}
</style>
