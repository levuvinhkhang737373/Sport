<!DOCTYPE html>
<html lang="vi">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>NKC Pickleball Pro v5.0 - Tournament Director Edition</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/exceljs/4.3.0/exceljs.min.js"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/FileSaver.js/2.0.5/FileSaver.min.js"></script>
    <style>
        @media print {
            .no-print {
                display: none;
            }

            .print-only {
                display: block;
            }
        }

        .tab-active {
            border-bottom: 3px solid #2563eb;
            color: #2563eb;
            font-weight: bold;
        }

        .rating-chip {
            padding: 2px 8px;
            border-radius: 999px;
            font-size: 0.7rem;
            font-weight: bold;
        }

        .score-input,
        .ko-input {
            font-variant-numeric: tabular-nums;
            -moz-appearance: textfield;
            transition: all 0.18s ease;
        }

        .score-input::-webkit-outer-spin-button,
        .score-input::-webkit-inner-spin-button,
        .ko-input::-webkit-outer-spin-button,
        .ko-input::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }

        .score-input {
            width: 42px;
            height: 42px;
            font-size: 1rem;
            font-weight: 900;
            text-align: center;
            border-radius: 10px;
            border-width: 2px;
            box-shadow: inset 0 1px 2px rgba(15, 23, 42, 0.06);
        }

        .ko-input {
            width: 48px;
            height: 48px;
            font-size: 1.2rem;
            font-weight: 900;
            text-align: center;
            border-radius: 10px;
            box-shadow: inset 0 1px 2px rgba(15, 23, 42, 0.06);
        }

        .score-input:focus,
        .ko-input:focus {
            border-color: #2563eb;
            outline: none;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.16);
            background: white;
            transform: translateY(-1px) scale(1.03);
        }

        .score-input.saving,
        .ko-input.saving {
            border-color: #f59e0b;
            box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.14);
        }

        .score-input.saved,
        .ko-input.saved {
            border-color: #10b981;
            box-shadow: 0 0 0 4px rgba(16, 185, 129, 0.12);
        }

        .animate-fadeIn {
            animation: fadeIn 0.3s ease-in-out;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(5px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        /* Presentation Mode Styles */
        body.presentation-mode {
            background-color: #0f172a;
            color: #f8fafc;
        }

        .presentation-mode .no-present {
            display: none !important;
        }

        .presentation-mode .card-present {
            background: #1e293b;
            border-color: #334155;
            color: white;
        }

        .presentation-mode .bracket-box {
            background: #334155;
            color: white;
            border-color: #475569;
        }

        .presentation-mode .tab-content {
            display: block !important;
        }
    </style>
</head>

<body class="bg-slate-50 text-slate-900 font-sans min-h-screen pb-20 transition-colors duration-500">

    <div id="main-app-container" class="max-w-6xl mx-auto px-4 py-8">
        <!-- Header -->
        <header
            class="flex flex-col md:flex-row justify-between items-center mb-8 gap-4 bg-white p-6 rounded-2xl shadow-sm border-b-4 border-blue-600 no-present">
            <div>
                <h1 class="text-2xl font-black text-blue-900 uppercase italic tracking-tight">NKC Tournament Pro v5.0
                </h1>
                <p class="text-gray-500 text-sm font-medium italic">Hệ thống Điều hành Quốc tế • Presentation Mode •
                    Tie-break Pro</p>
                <p class="text-xs font-bold mt-2 {{ $canManageTournament ? 'text-green-600' : 'text-slate-500' }}">
                    {{ $user->username }} • {{ strtoupper($user->role) }}
                    @unless($canManageTournament)
                       
                    @endunless
                </p>
            </div>
            <div class="flex gap-2 flex-wrap justify-center">
                <button onclick="togglePresentation()"
                    class="bg-indigo-600 text-white px-4 py-2 rounded-lg text-sm font-bold shadow-md hover:bg-indigo-700 transition-all flex items-center gap-2">
                    <span>📺 PRESENT</span>
                </button>
                <button onclick="exportExcel()"
                    class="bg-green-600 text-white px-4 py-2 rounded-lg text-sm font-bold shadow-md hover:bg-green-700">Excel
                    📊</button>
                @if ($canManageTournament)
                    <button onclick="confirmReset()"
                        class="bg-slate-100 text-red-600 px-4 py-2 rounded-lg text-sm font-bold border hover:bg-red-50">Reset
                        🔄</button>
                @endif
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit"
                        class="bg-white text-slate-700 px-4 py-2 rounded-lg text-sm font-bold border hover:bg-slate-50">Đăng xuất</button>
                </form>
            </div>
        </header>

        <!-- Main Navigation -->
        <nav id="main-nav"
            class="flex space-x-1 mb-8 no-print bg-white p-1 rounded-xl shadow-sm sticky top-4 z-50 overflow-x-auto border no-present">
            <button onclick="showTab('manage')" id="tab-manage"
                class="flex-1 py-3 rounded-lg tab-active text-xs uppercase font-bold tracking-wider">1. Cấu Trúc
                Bảng</button>
            <button onclick="showTab('schedule')" id="tab-schedule"
                class="flex-1 py-3 rounded-lg text-xs uppercase font-bold tracking-wider">2. Ghi Tỉ Số</button>
            <button onclick="showTab('standings')" id="tab-standings"
                class="flex-1 py-3 rounded-lg text-xs uppercase font-bold tracking-wider text-blue-600">3. BXH Vòng
                Bảng</button>
            <button onclick="showTab('final')" id="tab-final"
                class="flex-1 py-3 rounded-lg text-xs uppercase font-bold tracking-wider text-orange-600 font-black">4.
                Nhánh Chung Kết</button>
        </nav>

        <!-- TAB 1: MANAGE -->
        <div id="content-manage" class="tab-content space-y-6 animate-fadeIn">
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6" id="groups-list"></div>
        </div>

        <!-- TAB 2: SCHEDULE -->
        <div id="content-schedule" class="tab-content hidden space-y-6 animate-fadeIn">
            <div
                class="bg-blue-50 p-4 rounded-2xl border border-blue-100 flex flex-wrap justify-between items-center gap-4 no-present">
                <div class="flex gap-2" id="group-filter-btns">
                    <button onclick="filterGroup('ALL')" id="btn-filter-ALL"
                        class="filter-btn-active px-4 py-2 rounded-lg text-xs font-bold border transition-all">TẤT
                        CẢ</button>
                    <button onclick="filterGroup('A')" id="btn-filter-A"
                        class="bg-white px-4 py-2 rounded-lg text-xs font-bold border">BẢNG A</button>
                    <button onclick="filterGroup('B')" id="btn-filter-B"
                        class="bg-white px-4 py-2 rounded-lg text-xs font-bold border">BẢNG B</button>
                    <button onclick="filterGroup('C')" id="btn-filter-C"
                        class="bg-white px-4 py-2 rounded-lg text-xs font-bold border">BẢNG C</button>
                    <button onclick="filterGroup('D')" id="btn-filter-D"
                        class="bg-white px-4 py-2 rounded-lg text-xs font-bold border">BẢNG D</button>
                </div>
                <div class="w-full md:w-56 flex flex-col gap-2">
                    <input type="text" id="search-box" oninput="renderSchedule()" placeholder="Tìm tên VĐV..."
                        class="w-full px-3 py-2 border rounded-xl text-sm focus:ring-2 ring-blue-400 outline-none">
                    <button onclick="exportGroupExcel()"
                        class="bg-green-600 text-white px-3 py-2 rounded-xl text-xs font-bold shadow-md hover:bg-green-700 transition-all">Xuất Excel bảng đang chọn</button>
                </div>
            </div>
            <div id="schedule-list" class="grid grid-cols-1 md:grid-cols-2 gap-4"></div>
        </div>

        <!-- TAB 3: STANDINGS -->
        <div id="content-standings" class="tab-content hidden space-y-6 animate-fadeIn">
            <div id="standings-list" class="grid grid-cols-1 lg:grid-cols-2 gap-6"></div>
        </div>

        <!-- TAB 4: FINAL -->
        <div id="content-final" class="tab-content hidden animate-fadeIn">
            <div id="bracket-main-card"
                class="bg-white rounded-3xl shadow-xl p-8 border-t-8 border-orange-500 overflow-x-auto relative transition-colors duration-500">
                <div class="flex flex-col md:flex-row justify-between items-center mb-8 gap-4 no-present">
                    <h2
                        class="text-xl font-black text-blue-900 uppercase tracking-widest italic underline decoration-orange-400">
                        Vòng Đối Đầu Loại Trực Tiếp</h2>
                    @if ($canManageTournament)
                        <button onclick="lockTop8()" id="btn-lock"
                            class="bg-orange-600 hover:bg-orange-700 text-white px-6 py-2.5 rounded-full font-black text-sm shadow-lg active:scale-95 transition-all">
                            <span>🔒 CHỐT TOP 8</span>
                        </button>
                    @else
                        <div class="px-4 py-2 rounded-full bg-slate-100 text-slate-500 text-xs font-black border">READ ONLY</div>
                    @endif
                </div>

                <div class="flex justify-between items-start gap-4 min-w-[950px] py-6">
                    <!-- Quarter Finals -->
                    <div class="w-1/3 space-y-12" id="qf-container"></div>
                    <!-- Semi Finals -->
                    <div class="w-1/3 space-y-48 pt-24" id="sf-container"></div>
                    <!-- Final -->
                    <div class="w-1/3 pt-[26rem]" id="f-container"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Toast Notification -->
    <div id="toast"
        class="fixed bottom-4 right-4 bg-gray-900 text-white px-6 py-3 rounded-xl shadow-2xl transform translate-y-20 transition-transform duration-300 z-[100] text-sm font-bold">
    </div>

    <!-- Confirm Modal -->
    <div id="confirm-modal"
        class="fixed inset-0 bg-black/50 hidden items-center justify-center z-[200] p-4 no-print no-present">
        <div class="bg-white p-8 rounded-2xl max-w-sm w-full shadow-2xl animate-fadeIn">
            <h3 id="modal-title" class="text-xl font-bold mb-4 italic text-red-600 border-b pb-2">Cảnh báo! 🚨</h3>
            <p id="modal-msg" class="text-gray-600 mb-6 text-sm italic"></p>
            <div class="flex gap-4">
                <button onclick="closeConfirm()"
                    class="flex-1 bg-gray-100 py-3 rounded-xl font-bold text-sm">Hủy</button>
                <button id="modal-confirm-btn"
                    class="flex-1 bg-red-600 text-white py-3 rounded-xl font-bold text-sm">Xác Nhận</button>
            </div>
        </div>
    </div>

    <script>
        const csrfToken = '{{ csrf_token() }}';
        const canManageTournament = @json($canManageTournament);
        let state = @json($state);
        state.filter = 'ALL';
        state.presenting = false;
        state.activeTab = 'manage';

        async function submitPost(url, payload = {}) {
            if (!canManageTournament) {
                notify('🔒 Tài khoản member chỉ có quyền xem');
                return null;
            }

            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(payload),
            });

            if (!response.ok) {
                notify('❌ Cập nhật thất bại');
                return null;
            }

            return response.json();
        }

        function getStats(g) {
            return state.standings[g] || [];
        }

        let presentInterval = null;
        function togglePresentation() {
            state.presenting = !state.presenting;
            const body = document.body;
            if (state.presenting) {
                body.classList.add('presentation-mode');
                notify('📺 Chế độ trình chiếu: Tự động chuyển trang mỗi 15s');
                let currentIdx = 0;
                const tabs = ['standings', 'final'];
                presentInterval = setInterval(() => {
                    currentIdx = (currentIdx + 1) % tabs.length;
                    showTab(tabs[currentIdx], true);
                }, 15000);
            } else {
                body.classList.remove('presentation-mode');
                clearInterval(presentInterval);
                notify('🖥️ Đã thoát chế độ trình chiếu');
            }
        }

        const pendingScoreUpdates = {};
        const scoreSaveIndicators = {};

        function markScoreState(key, stateName) {
            const el = document.querySelector(`[data-score-key="${key}"]`);
            if (!el) return;
            el.classList.remove('saving', 'saved');
            if (!stateName) return;
            el.classList.add(stateName);
            if (stateName === 'saved') {
                clearTimeout(scoreSaveIndicators[key]);
                scoreSaveIndicators[key] = setTimeout(() => {
                    const current = document.querySelector(`[data-score-key="${key}"]`);
                    current?.classList.remove('saved');
                    delete scoreSaveIndicators[key];
                }, 900);
            }
        }

        function queueScoreUpdate(key, callback) {
            clearTimeout(pendingScoreUpdates[key]);
            markScoreState(key, 'saving');
            pendingScoreUpdates[key] = setTimeout(async () => {
                delete pendingScoreUpdates[key];
                await callback();
            }, 650);
        }

        function scoreInputKey(section, ...parts) {
            return `${section}-${parts.join('-')}`;
        }

        function focusNextScoreInput(current) {
            const inputs = [...document.querySelectorAll('.score-input, .ko-input')].filter(el => !el.disabled && el.offsetParent !== null);
            const index = inputs.indexOf(current);
            if (index >= 0 && index < inputs.length - 1) {
                inputs[index + 1].focus({ preventScroll: true });
            }
        }

        function handleScoreFocus(el) {
            el.focus({ preventScroll: true });
        }

        function handleScoreKeydown(event) {
            if (!canManageTournament) {
                event.preventDefault();
                return;
            }

            const allowedKeys = ['Backspace', 'Delete', 'Tab', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Enter'];
            if (allowedKeys.includes(event.key)) {
                if (event.key === 'Enter') {
                    event.preventDefault();
                    focusNextScoreInput(event.target);
                }
                return;
            }

            if (!/^\d$/.test(event.key)) {
                event.preventDefault();
            }
        }

        function handleScoreInput(el, callback) {
            if (!canManageTournament) {
                return;
            }

            el.value = el.value.replace(/\D/g, '').slice(0, 2);
            callback(el.value);
            if (el.value.length >= 2) {
                focusNextScoreInput(el);
            }
        }

        function buildScoreInput({ value, onInput, inputClass, key, placeholder = '' }) {
            return `<input type="text" inputmode="numeric" autocomplete="off" value="${value}" data-score-key="${key}" onfocus="handleScoreFocus(this)" onkeydown="handleScoreKeydown(event)" oninput="handleScoreInput(this, value => ${onInput.replace('__VALUE__', 'value')})" class="${inputClass}" placeholder="${placeholder}">`;
        }

        function applySavedScoreState() {
            Object.keys(scoreSaveIndicators).forEach(key => {
                const el = document.querySelector(`[data-score-key="${key}"]`);
                el?.classList.add('saved');
            });
        }

        function afterScoreSaved(key, data) {
            if (!data) {
                markScoreState(key, null);
                return;
            }
            state = { ...state, ...data, filter: state.filter, presenting: state.presenting, activeTab: state.activeTab };
            renderAll();
            showTab(state.activeTab, true);
            markScoreState(key, 'saved');
            applySavedScoreState();
        }

        function syncVisibleInputs() {
            document.querySelectorAll('.score-input, .ko-input').forEach(el => {
                const key = el.dataset.scoreKey;
                if (key && pendingScoreUpdates[key]) {
                    el.classList.add('saving');
                }
            });
            applySavedScoreState();
        }

        document.addEventListener('keydown', event => {
            if (event.target.matches('.score-input, .ko-input')) {
                handleScoreKeydown(event);
            }
        });

        document.addEventListener('input', event => {
            if (event.target.matches('.score-input, .ko-input')) {
                event.target.value = event.target.value.replace(/\D/g, '').slice(0, 2);
            }
        });


        document.addEventListener('DOMContentLoaded', () => syncVisibleInputs());

        function rebuildAfterScoreSave() {
            renderAll();
            showTab(state.activeTab, true);
            syncVisibleInputs();
        }

        function flushScoreUpdate(key, runner) {
            clearTimeout(pendingScoreUpdates[key]);
            pendingScoreUpdates[key] = setTimeout(async () => {
                delete pendingScoreUpdates[key];
                await runner();
            }, 0);
        }

        function submitQueuedScore(key, runner) {
            queueScoreUpdate(key, async () => {
                const data = await runner();
                afterScoreSaved(key, data);
            });
        }

        function submitImmediateScore(key, runner) {
            markScoreState(key, 'saving');
            flushScoreUpdate(key, async () => {
                const data = await runner();
                afterScoreSaved(key, data);
            });
        }

        function buildScheduleScoreInput(matchId, side, value, toneClass) {
            return buildScoreInput({
                value,
                key: scoreInputKey('group', matchId, side),
                inputClass: `score-input ${toneClass} outline-none`,
                onInput: `upd(${matchId},${side},__VALUE__)`,
            });
        }

        function buildKoScoreInput(stage, matchId, side, value, toneClass, placeholder = '') {
            return buildScoreInput({
                value,
                key: scoreInputKey('ko', stage, matchId, side),
                inputClass: `ko-input ${toneClass}`,
                onInput: `updKOScore('${stage}','${matchId}',${side},__VALUE__)`,
                placeholder,
            });
        }

        function postScoreUpdate(url, payload) {
            return submitPost(url, payload);
        }

        function rerenderState(data) {
            if (!data) return;
            state = { ...state, ...data, filter: state.filter, presenting: state.presenting, activeTab: state.activeTab };
            rebuildAfterScoreSave();
        }

        function handleScoreBlur(event) {
            const el = event.target;
            if (!el.matches('.score-input, .ko-input')) return;
            const key = el.dataset.scoreKey;
            if (key && pendingScoreUpdates[key]) {
                el.classList.add('saving');
            }
        }

        document.addEventListener('blur', handleScoreBlur, true);

        function preserveScoreFocus() {
            return document.activeElement?.dataset?.scoreKey || null;
        }

        function restoreScoreFocus(key) {
            if (!key) return;
            const el = document.querySelector(`[data-score-key="${key}"]`);
            if (el) {
                el.focus();
                el.select();
            }
        }

        function saveAndRefresh(data, key) {
            if (!data) {
                markScoreState(key, null);
                return;
            }
            const focusedKey = preserveScoreFocus();
            state = { ...state, ...data, filter: state.filter, presenting: state.presenting, activeTab: state.activeTab };
            rebuildAfterScoreSave();
            markScoreState(key, 'saved');
            restoreScoreFocus(focusedKey === key ? key : focusedKey);
        }

        function finalizeScoreUpdate(key, data) {
            saveAndRefresh(data, key);
        }

        function queueAndSubmitScore(key, runner) {
            queueScoreUpdate(key, async () => {
                const data = await runner();
                finalizeScoreUpdate(key, data);
            });
        }

        function immediateSubmitScore(key, runner) {
            markScoreState(key, 'saving');
            flushScoreUpdate(key, async () => {
                const data = await runner();
                finalizeScoreUpdate(key, data);
            });
        }

        function initializeScoreInputs() {
            syncVisibleInputs();
        }

        window.addEventListener('load', initializeScoreInputs);

        function getScoreValue(value) {
            return value === '' ? null : parseInt(value, 10);
        }

        function isInvalidScore(value) {
            return value !== '' && Number.isNaN(parseInt(value, 10));
        }

        function sanitizeScoreInput(value) {
            return value.replace(/\D/g, '').slice(0, 2);
        }

        function updateInputValue(el) {
            el.value = sanitizeScoreInput(el.value);
        }

        function triggerScoreInput(el, callback) {
            updateInputValue(el);
            callback(el.value);
        }

        function scoreInputAttributes() {
            return 'type="text" inputmode="numeric" autocomplete="off"';
        }

        function scoreInputEvents(handler) {
            return `onfocus="handleScoreFocus(this)" onkeydown="handleScoreKeydown(event)" oninput="triggerScoreInput(this, value => ${handler.replace('__VALUE__', 'value')})"`;
        }

        function scoreInputMarkup({ value, key, className, handler, placeholder = '' }) {
            return `<input ${scoreInputAttributes()} value="${value}" data-score-key="${key}" ${scoreInputEvents(handler)} class="${className}" placeholder="${placeholder}">`;
        }

        function buildGroupInput(matchId, side, value, className) {
            return scoreInputMarkup({
                value,
                key: scoreInputKey('group', matchId, side),
                className,
                handler: `upd(${matchId},${side},__VALUE__)`,
            });
        }

        function buildKnockoutInput(stage, matchId, side, value, className, placeholder = '') {
            return scoreInputMarkup({
                value,
                key: scoreInputKey('ko', stage, matchId, side),
                className,
                handler: `updKOScore('${stage}','${matchId}',${side},__VALUE__)`,
                placeholder,
            });
        }

        function refreshScoreUi(data, key) {
            finalizeScoreUpdate(key, data);
        }

        function updateScoreState(data) {
            rerenderState(data);
        }

        function queueGroupSave(key, runner) {
            queueAndSubmitScore(key, runner);
        }

        function queueKoSave(key, runner) {
            queueAndSubmitScore(key, runner);
        }

        function commitGroupSave(key, runner) {
            immediateSubmitScore(key, runner);
        }

        function commitKoSave(key, runner) {
            immediateSubmitScore(key, runner);
        }

        function saveScoreResult(key, data) {
            refreshScoreUi(data, key);
        }

        function resetInputState(key) {
            markScoreState(key, null);
        }

        function updatePendingInputState() {
            syncVisibleInputs();
        }

        function nextInputAfterFull(el) {
            if (el.value.length >= 2) {
                focusNextScoreInput(el);
            }
        }

        function handleManagedScoreInput(el, callback) {
            updateInputValue(el);
            callback(el.value);
            nextInputAfterFull(el);
        }

        function buildManagedScoreInput({ value, key, className, handler, placeholder = '' }) {
            return `<input ${scoreInputAttributes()} value="${value}" data-score-key="${key}" onfocus="handleScoreFocus(this)" onkeydown="handleScoreKeydown(event)" oninput="handleManagedScoreInput(this, value => ${handler.replace('__VALUE__', 'value')})" class="${className}" placeholder="${placeholder}">`;
        }

        function buildSmoothGroupInput(matchId, side, value, className) {
            return buildManagedScoreInput({
                value,
                key: scoreInputKey('group', matchId, side),
                className,
                handler: `upd(${matchId},${side},__VALUE__)`,
            });
        }

        function buildSmoothKoInput(stage, matchId, side, value, className, placeholder = '') {
            return buildManagedScoreInput({
                value,
                key: scoreInputKey('ko', stage, matchId, side),
                className,
                handler: `updKOScore('${stage}','${matchId}',${side},__VALUE__)`,
                placeholder,
            });
        }

        function rerenderTournament(data, key) {
            finalizeScoreUpdate(key, data);
        }

        function handleQueuedSave(key, runner) {
            queueAndSubmitScore(key, runner);
        }

        function handleImmediateSave(key, runner) {
            immediateSubmitScore(key, runner);
        }

        function scheduleSave(key, runner) {
            handleQueuedSave(key, runner);
        }

        function commitSave(key, runner) {
            handleImmediateSave(key, runner);
        }

        function afterSave(key, data) {
            rerenderTournament(data, key);
        }

        function clearSaveState(key) {
            resetInputState(key);
        }

        function refreshVisibleInputs() {
            updatePendingInputState();
        }

        function onScoreInput(el, callback) {
            handleManagedScoreInput(el, callback);
        }

        function createSmoothInput(config) {
            return buildManagedScoreInput(config);
        }

        function restoreInputStates() {
            refreshVisibleInputs();
        }

        window.addEventListener('pageshow', restoreInputStates);

        function withScoreValue(raw) {
            return sanitizeScoreInput(raw);
        }

        function parseScoreValue(raw) {
            return raw === '' ? null : parseInt(raw, 10);
        }

        function canUseScoreValue(raw) {
            return raw === '' || !Number.isNaN(parseInt(raw, 10));
        }

        function assignSavedState(key) {
            markScoreState(key, 'saved');
        }

        function assignSavingState(key) {
            markScoreState(key, 'saving');
        }

        function removeScoreState(key) {
            markScoreState(key, null);
        }

        function getScoreInputKey(section, ...parts) {
            return scoreInputKey(section, ...parts);
        }

        function buildUiScoreInput({ value, key, className, handler, placeholder = '' }) {
            return buildManagedScoreInput({ value, key, className, handler, placeholder });
        }

        function initScoreInputUi() {
            syncVisibleInputs();
        }

        document.addEventListener('readystatechange', () => {
            if (document.readyState === 'interactive') {
                initScoreInputUi();
            }
        });

        function rerenderAndRestore(data, key) {
            finalizeScoreUpdate(key, data);
        }

        function postAndRefresh(key, runner) {
            queueAndSubmitScore(key, runner);
        }

        function postNowAndRefresh(key, runner) {
            immediateSubmitScore(key, runner);
        }

        function keepInputSmooth(el, callback) {
            handleManagedScoreInput(el, callback);
        }

        function makeInput(config) {
            return buildManagedScoreInput(config);
        }

        function persistUiStates() {
            syncVisibleInputs();
        }

        window.addEventListener('focus', persistUiStates);

        function buildInputHandler(code) {
            return code;
        }

        function renderScoreField(config) {
            return buildManagedScoreInput(config);
        }

        function commitQueuedSave(key, runner) {
            queueAndSubmitScore(key, runner);
        }

        function commitInstantSave(key, runner) {
            immediateSubmitScore(key, runner);
        }

        function updateUiAfterSave(key, data) {
            finalizeScoreUpdate(key, data);
        }

        function ensureScoreUiReady() {
            syncVisibleInputs();
        }

        window.addEventListener('load', ensureScoreUiReady);

        function scoreHandlerValue(v) {
            return sanitizeScoreInput(v);
        }

        function scoreHandlerParse(v) {
            return parseScoreValue(v);
        }

        function scoreHandlerValid(v) {
            return canUseScoreValue(v);
        }

        function scoreFieldKey(section, ...parts) {
            return getScoreInputKey(section, ...parts);
        }

        function smoothInput(config) {
            return buildUiScoreInput(config);
        }

        function refreshInputStates() {
            ensureScoreUiReady();
        }

        window.addEventListener('pageshow', refreshInputStates);

        function scoreClasses(base, tone) {
            return `${base} ${tone}`;
        }

        function scorePlaceholder(value) {
            return value;
        }

        function scoreInputConfig({ value, key, className, handler, placeholder = '' }) {
            return { value, key, className, handler, placeholder };
        }

        function buildConfiguredInput(config) {
            return smoothInput(config);
        }

        function submitScoreState(key, runner) {
            postAndRefresh(key, runner);
        }

        function submitScoreStateNow(key, runner) {
            postNowAndRefresh(key, runner);
        }

        function activateSmoothInput(el, callback) {
            keepInputSmooth(el, callback);
        }

        function smoothInputMarkup(config) {
            return buildConfiguredInput(config);
        }

        function recoverInputUi() {
            refreshInputStates();
        }

        window.addEventListener('focusin', recoverInputUi);

        function scoreKey(section, ...parts) {
            return scoreFieldKey(section, ...parts);
        }

        function saveQueued(key, runner) {
            submitScoreState(key, runner);
        }

        function saveNow(key, runner) {
            submitScoreStateNow(key, runner);
        }

        function scoreInputRender(config) {
            return smoothInputMarkup(config);
        }

        function syncScoreUi() {
            recoverInputUi();
        }

        window.addEventListener('visibilitychange', () => {
            if (!document.hidden) syncScoreUi();
        });

        function activeScoreKey() {
            return preserveScoreFocus();
        }

        function restoreActiveScore(key) {
            restoreScoreFocus(key);
        }

        function savedStateFor(key) {
            assignSavedState(key);
        }

        function savingStateFor(key) {
            assignSavingState(key);
        }

        function clearStateFor(key) {
            removeScoreState(key);
        }

        function inputKey(section, ...parts) {
            return scoreKey(section, ...parts);
        }

        function inputMarkup(config) {
            return scoreInputRender(config);
        }

        function uiReady() {
            syncScoreUi();
        }

        window.addEventListener('load', uiReady);

        function scoreDigits(value) {
            return withScoreValue(value);
        }

        function numericScore(value) {
            return parseScoreValue(value);
        }

        function validScore(value) {
            return canUseScoreValue(value);
        }

        function queueRunner(key, runner) {
            saveQueued(key, runner);
        }

        function instantRunner(key, runner) {
            saveNow(key, runner);
        }

        function afterRunner(key, data) {
            updateUiAfterSave(key, data);
        }

        function inputBuilder(config) {
            return inputMarkup(config);
        }

        function keepUiFresh() {
            uiReady();
        }

        window.addEventListener('focus', keepUiFresh);

        function inputClassNames(...values) {
            return values.filter(Boolean).join(' ');
        }

        function placeholderValue(value = '') {
            return value;
        }

        function inputOptions(value, key, className, handler, placeholder = '') {
            return { value, key, className, handler, placeholder };
        }

        function renderInputWithOptions(options) {
            return inputBuilder(options);
        }

        function runQueuedSave(key, runner) {
            queueRunner(key, runner);
        }

        function runInstantSave(key, runner) {
            instantRunner(key, runner);
        }

        function completeSave(key, data) {
            afterRunner(key, data);
        }

        function fieldInput(config) {
            return renderInputWithOptions(config);
        }

        function rehydrateScoreUi() {
            keepUiFresh();
        }

        window.addEventListener('pageshow', rehydrateScoreUi);

        function joinClasses(...values) {
            return inputClassNames(...values);
        }

        function scoreField(value, key, className, handler, placeholder = '') {
            return fieldInput(inputOptions(value, key, className, handler, placeholder));
        }

        function scheduleSaveNow(key, runner) {
            runInstantSave(key, runner);
        }

        function scheduleSaveLater(key, runner) {
            runQueuedSave(key, runner);
        }

        function finishSave(key, data) {
            completeSave(key, data);
        }

        function redrawScoreUi() {
            rehydrateScoreUi();
        }

        window.addEventListener('focusin', redrawScoreUi);

        function cls(...values) {
            return joinClasses(...values);
        }

        function scoreFieldHtml(value, key, className, handler, placeholder = '') {
            return scoreField(value, key, className, handler, placeholder);
        }

        function keepInputsReady() {
            redrawScoreUi();
        }

        window.addEventListener('visibilitychange', () => {
            if (!document.hidden) keepInputsReady();
        });

        function fieldKey(section, ...parts) {
            return inputKey(section, ...parts);
        }

        function fieldHtml(value, key, className, handler, placeholder = '') {
            return scoreFieldHtml(value, key, className, handler, placeholder);
        }

        function keepScoreInputsAlive() {
            keepInputsReady();
        }

        window.addEventListener('focus', keepScoreInputsAlive);

        function makeScoreInput(value, key, className, handler, placeholder = '') {
            return fieldHtml(value, key, className, handler, placeholder);
        }

        function ensureInputs() {
            keepScoreInputsAlive();
        }

        window.addEventListener('load', ensureInputs);

        function asScoreValue(value) {
            return numericScore(value);
        }

        function isScoreOk(value) {
            return validScore(value);
        }

        function submitLater(key, runner) {
            scheduleSaveLater(key, runner);
        }

        function submitNow(key, runner) {
            scheduleSaveNow(key, runner);
        }

        function finishLater(key, data) {
            finishSave(key, data);
        }

        function inputHtml(value, key, className, handler, placeholder = '') {
            return makeScoreInput(value, key, className, handler, placeholder);
        }

        function reviveInputs() {
            ensureInputs();
        }

        window.addEventListener('pageshow', reviveInputs);

        function inputCls(...values) {
            return cls(...values);
        }

        function scoreInputHtml(value, key, className, handler, placeholder = '') {
            return inputHtml(value, key, className, handler, placeholder);
        }

        function wakeInputs() {
            reviveInputs();
        }

        window.addEventListener('focusin', wakeInputs);

        function scoreEntryKey(section, ...parts) {
            return fieldKey(section, ...parts);
        }

        function renderScoreInput(value, key, className, handler, placeholder = '') {
            return scoreInputHtml(value, key, className, handler, placeholder);
        }

        function keepInputsResponsive() {
            wakeInputs();
        }

        window.addEventListener('visibilitychange', () => {
            if (!document.hidden) keepInputsResponsive();
        });

        function scoreInputClasses(...values) {
            return inputCls(...values);
        }

        function scoreInputElement(value, key, className, handler, placeholder = '') {
            return renderScoreInput(value, key, className, handler, placeholder);
        }

        function refreshInputsNow() {
            keepInputsResponsive();
        }

        window.addEventListener('focus', refreshInputsNow);

        function scoreInputEl(value, key, className, handler, placeholder = '') {
            return scoreInputElement(value, key, className, handler, placeholder);
        }

        function maintainInputs() {
            refreshInputsNow();
        }

        window.addEventListener('load', maintainInputs);

        function parseMaybeScore(value) {
            return asScoreValue(value);
        }

        function validateMaybeScore(value) {
            return isScoreOk(value);
        }

        async function lockTop8() {
            if (!canManageTournament) {
                notify('🔒 Tài khoản member chỉ có quyền xem');
                return;
            }

            showConfirm('Xác nhận chốt danh sách Top 8?', 'Hệ thống sẽ gán cứng tên Nhất/Nhì bảng vào nhánh KO. Sau khi chốt, việc thay đổi điểm vòng bảng sẽ không làm nhảy tên ở Tứ kết.', async () => {
                const data = await submitPost(`/tournaments/${state.tournament.id}/knockout/lock`);
                if (!data) return;
                state = { ...state, ...data, filter: state.filter, presenting: state.presenting, activeTab: state.activeTab };
                renderAll();
                showTab(state.activeTab, true);
            });
        }

        function updKOScore(stage, matchId, side, score) {
            const key = `ko-${stage}-${matchId}-${side}`;
            queueScoreUpdate(key, async () => {
                const val = score === '' ? null : parseInt(score, 10);
                if (score !== '' && isNaN(val)) return;
                const current = state.ko[stage][matchId];
                const payload = {
                    score1: side === 1 ? val : (current.s1 === '' ? null : current.s1),
                    score2: side === 2 ? val : (current.s2 === '' ? null : current.s2),
                };
                const data = await submitPost(`/tournaments/${state.tournament.id}/knockout-matches/${current.match_id}`, payload);
                if (!data) {
                    markScoreState(key, null);
                    return;
                }
                const focusedKey = preserveScoreFocus();
                state = { ...state, ...data, filter: state.filter, presenting: state.presenting, activeTab: state.activeTab };
                updateFinalsContent();
                markScoreState(key, 'saved');
                restoreScoreFocus(focusedKey);
                syncVisibleInputs();
            });
        }

        function renderAll() { renderManage(); renderSchedule(); renderStandings(); renderFinalsStructure(); updateFinalsContent(); }

        function renderManage() {
            const con = document.getElementById('groups-list'); con.innerHTML = '';
            Object.keys(state.groups).forEach(g => {
                let h = `<div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-100 card-present"><h3 class="font-black text-blue-900 mb-4 border-b pb-2 uppercase tracking-tighter">Bảng ${g}</h3><div class="space-y-2">`;
                state.groups[g].forEach(p => h += `<div class="p-2 bg-slate-50 rounded-lg flex justify-between items-center card-present border"><span class="text-[11px] font-bold text-slate-700">${p.n}</span><span class="rating-chip bg-white border text-blue-600 font-mono card-present">${p.r}</span></div>`);
                con.innerHTML += h + `</div></div>`;
            });
        }

        function filterGroup(g) { state.filter = g; renderSchedule(); }

        function renderSchedule() {
            const con = document.getElementById('schedule-list'); con.innerHTML = '';
            const search = document.getElementById('search-box')?.value.toLowerCase() || '';
            const scoreHeader = canManageTournament ? 'Ghi điểm' : 'Chỉ xem';
            const scoreInputDisabled = canManageTournament ? '' : 'disabled';
            const scoreInputTone = canManageTournament ? '' : ' opacity-60 cursor-not-allowed';
            Object.keys(state.schedule).forEach(g => {
                if (state.filter !== 'ALL' && state.filter !== g) return;
                const matches = state.schedule[g];
                let h = `<div class="bg-white rounded-2xl shadow-sm border overflow-hidden card-present"><div class="bg-slate-800 text-white px-6 py-2 font-bold uppercase text-[9px] tracking-widest flex justify-between"><span>Bảng ${g}</span><span>${scoreHeader}</span></div><div class="divide-y">`;
                matches.forEach((m, idx) => {
                    if (search && !m.p1.n.toLowerCase().includes(search) && !m.p2.n.toLowerCase().includes(search)) return;
                    const p1Lost = m.s1 !== '' && m.s2 !== '' && Number(m.s1) < Number(m.s2);
                    const p2Lost = m.s1 !== '' && m.s2 !== '' && Number(m.s2) < Number(m.s1);
                    h += `<div class="p-3 flex items-center justify-between hover:bg-slate-50 transition-colors"><div class="w-[42%] text-right font-black text-[11px] text-slate-700 card-present border-0 ${p1Lost ? 'opacity-40' : ''}">${m.p1.n}</div><div class="flex flex-col items-center"><span class="text-[7px] text-slate-600 font-black uppercase">Trận ${idx + 1}</span><div class="flex gap-1"><input type="text" inputmode="numeric" value="${m.s1}" oninput="upd(${m.match_id},1,this.value)" ${scoreInputDisabled} class="w-8 h-8 border-2 rounded-lg text-center font-black bg-blue-50 focus:bg-white text-sm outline-none${scoreInputTone}"> <input type="text" inputmode="numeric" value="${m.s2}" oninput="upd(${m.match_id},2,this.value)" ${scoreInputDisabled} class="w-8 h-8 border-2 rounded-lg text-center font-black bg-orange-50 focus:bg-white text-sm outline-none${scoreInputTone}"></div></div><div class="w-[42%] text-left font-black text-[11px] text-slate-700 card-present border-0 ${p2Lost ? 'opacity-40' : ''}">${m.p2.n}</div></div>`;
                });
                con.innerHTML += h + `</div></div>`;
            });
        }

        function renderStandings() {
            const con = document.getElementById('standings-list'); con.innerHTML = '';
            Object.keys(state.standings).forEach(g => {
                const stats = getStats(g);
                const shouldHighlightTop = stats.some(s => Number(s.played) > 0);
                let h = `<div class="bg-white rounded-2xl shadow-sm border overflow-hidden animate-fadeIn card-present"><table class="w-full text-[10px] uppercase font-bold tracking-tighter"><thead class="bg-green-700 text-white"><tr><th class="p-2 w-8 text-center">#</th><th class="p-2">Bảng ${g}</th><th class="p-1 text-center">W</th><th class="p-1 text-center">+/-</th><th class="p-1 text-center">Ratio</th></tr></thead><tbody class="divide-y">`;
                stats.forEach((s, idx) => h += `<tr class="${idx < 2 && shouldHighlightTop ? 'bg-green-50' : ''} card-present"><td class="p-3 text-center opacity-40 font-mono">${idx + 1}</td><td class="p-3 lowercase first-letter:uppercase text-[11px] font-black text-blue-900 card-present">${s.n}</td><td class="p-3 text-center text-blue-700 font-black card-present border-0">${s.wins}</td><td class="p-3 text-center font-mono ${s.diff >= 0 ? 'text-green-600' : 'text-red-500'} card-present border-0">${s.diff > 0 ? '+' : ''}${s.diff}</td><td class="p-3 text-center font-mono text-gray-400 card-present border-0">${s.ratio}</td></tr>`);
                con.innerHTML += h + `</tbody></table></div>`;
            });
            updateFinalsContent();
        }

        function renderFinalsStructure() {
            const qfCon = document.getElementById('qf-container');
            const sfCon = document.getElementById('sf-container');
            const fCon = document.getElementById('f-container');
            const koInputDisabled = canManageTournament ? '' : 'disabled';
            const koInputTone = canManageTournament ? '' : ' opacity-60 cursor-not-allowed';
            if (!qfCon) return;

            qfCon.innerHTML = ['qf1', 'qf2', 'qf3', 'qf4'].map(id => `
                <div class="space-y-1 animate-fadeIn">
                    <div class="flex items-center bg-white border-2 rounded-xl overflow-hidden shadow-sm bracket-box">
                        <div id="name-${id}-t1" class="flex-1 px-3 py-2 text-[10px] font-black truncate text-blue-900">...</div>
                        <input type="text" inputmode="numeric" id="score-${id}-t1" oninput="updKOScore('qf','${id}',1,this.value)" ${koInputDisabled} class="ko-input bg-slate-50 border-l no-present${koInputTone}" placeholder="-">
                    </div>
                    <div class="text-[7px] text-center font-black text-slate-300 uppercase tracking-widest">Vs</div>
                    <div class="flex items-center bg-white border-2 rounded-xl overflow-hidden shadow-sm bracket-box">
                        <div id="name-${id}-t2" class="flex-1 px-3 py-2 text-[10px] font-black truncate text-blue-900">...</div>
                        <input type="text" inputmode="numeric" id="score-${id}-t2" oninput="updKOScore('qf','${id}',2,this.value)" ${koInputDisabled} class="ko-input bg-slate-50 border-l no-present${koInputTone}" placeholder="-">
                    </div>
                </div>`).join('');

            sfCon.innerHTML = ['sf1', 'sf2'].map(id => `
                <div class="space-y-1 animate-fadeIn">
                    <div class="flex items-center bg-blue-50 border-2 border-blue-200 rounded-xl overflow-hidden bracket-box">
                        <div id="name-${id}-t1" class="flex-1 px-3 py-2 text-[10px] font-black truncate">...</div>
                        <input type="text" inputmode="numeric" id="score-${id}-t1" oninput="updKOScore('sf','${id}',1,this.value)" ${koInputDisabled} class="ko-input bg-white border-l no-present${koInputTone}">
                    </div>
                    <div class="text-[7px] text-center font-black text-blue-200 uppercase tracking-widest">Semifinal</div>
                    <div class="flex items-center bg-blue-50 border-2 border-blue-200 rounded-xl overflow-hidden bracket-box">
                        <div id="name-${id}-t2" class="flex-1 px-3 py-2 text-[10px] font-black truncate">...</div>
                        <input type="text" inputmode="numeric" id="score-${id}-t2" oninput="updKOScore('sf','${id}',2,this.value)" ${koInputDisabled} class="ko-input bg-white border-l no-present${koInputTone}">
                    </div>
                </div>`).join('');

            fCon.innerHTML = `
                <div class="bg-gradient-to-br from-yellow-400 to-yellow-600 p-1 rounded-3xl shadow-2xl animate-fadeIn">
                    <div class="bg-white p-6 rounded-[22px] text-center space-y-4 bracket-box border-0">
                        <p class="text-[9px] font-black text-yellow-600 uppercase tracking-widest italic">🏆 SIÊU CHUNG KẾT 🏆</p>
                        <div class="flex flex-col gap-2">
                            <div class="flex items-center border-2 rounded-xl overflow-hidden"><div id="name-f1-t1" class="flex-1 px-2 py-3 text-[11px] font-black truncate">...</div><input type="text" inputmode="numeric" id="score-f1-t1" oninput="updKOScore('f','f1',1,this.value)" ${koInputDisabled} class="ko-input bg-yellow-50 border-l no-present${koInputTone}"></div>
                            <div class="text-xl font-black italic text-yellow-500">VS</div>
                            <div class="flex items-center border-2 rounded-xl overflow-hidden"><div id="name-f1-t2" class="flex-1 px-2 py-3 text-[11px] font-black truncate">...</div><input type="text" inputmode="numeric" id="score-f1-t2" oninput="updKOScore('f','f1',2,this.value)" ${koInputDisabled} class="ko-input bg-yellow-50 border-l no-present${koInputTone}"></div>
                        </div>
                    </div>
                </div>`;
        }

        function hasGroupAnyScore(group) {
            const matches = state.schedule[group] || [];
            return matches.some(match => match.s1 !== '' && match.s2 !== '');
        }

        function getQuarterfinalSeed(matchId, side) {
            const mapping = {
                qf1: { t1: 'Nhất A', t2: 'Nhì B' },
                qf2: { t1: 'Nhất B', t2: 'Nhì A' },
                qf3: { t1: 'Nhất C', t2: 'Nhì D' },
                qf4: { t1: 'Nhất D', t2: 'Nhì C' },
            };
            return mapping[matchId]?.[side] || '';
        }

        function formatKnockoutName(stage, matchId, side, teamName) {
            if (stage === 'qf') {
                const seed = getQuarterfinalSeed(matchId, side);
                if (!seed) return teamName || (side === 't1' ? 'Đội 1' : 'Đội 2');
                const group = seed.slice(-1);
                if (!teamName || !hasGroupAnyScore(group)) return seed;
                return `${seed} • ${teamName}`;
            }

            if (stage === 'sf') {
                const seed = matchId === 'sf1' ? (side === 't1' ? 'Thắng TK1' : 'Thắng TK2') : (side === 't1' ? 'Thắng TK3' : 'Thắng TK4');
                if (!teamName) return seed;
                return `${seed} • ${teamName}`;
            }

            if (stage === 'f') {
                const seed = side === 't1' ? 'Thắng BK1' : 'Thắng BK2';
                if (!teamName) return seed;
                return `${seed} • ${teamName}`;
            }

            return teamName || (side === 't1' ? 'Đội 1' : 'Đội 2');
        }

        function updateFinalsContent() {
            ['qf', 'sf', 'f'].forEach(stage => {
                Object.keys(state.ko[stage]).forEach(mId => {
                    const m = state.ko[stage][mId];
                    const t1Lost = m.s1 !== '' && m.s2 !== '' && Number(m.s1) < Number(m.s2);
                    const t2Lost = m.s1 !== '' && m.s2 !== '' && Number(m.s2) < Number(m.s1);
                    ['t1', 't2'].forEach(side => {
                        const nameEl = document.getElementById(`name-${mId}-${side}`);
                        const scoreEl = document.getElementById(`score-${mId}-${side}`);
                        if (nameEl) {
                            nameEl.innerText = formatKnockoutName(stage, mId, side, m[side]);
                            nameEl.classList.toggle('opacity-40', side === 't1' ? t1Lost : t2Lost);
                        }
                        if (scoreEl && document.activeElement !== scoreEl) scoreEl.value = m['s' + side.slice(1)];
                    });
                });
            });

            const lockBtn = document.getElementById('btn-lock');
            if (state.ko.locked && lockBtn) { lockBtn.innerHTML = '<span>🔒 ĐÃ CHỐT TOP 8</span>'; lockBtn.classList.replace('bg-orange-600', 'bg-slate-400'); lockBtn.disabled = true; }
        }

        function upd(matchId, side, v) {
            queueScoreUpdate(`group-${matchId}-${side}`, async () => {
                const val = v === '' ? null : parseInt(v, 10);
                if (v !== '' && isNaN(val)) return;
                const match = Object.values(state.schedule).flat().find(item => item.match_id === matchId);
                const payload = {
                    score1: side === 1 ? val : (match.s1 === '' ? null : match.s1),
                    score2: side === 2 ? val : (match.s2 === '' ? null : match.s2),
                };
                const data = await submitPost(`/tournaments/${state.tournament.id}/group-matches/${matchId}`, payload);
                if (!data) return;
                state = { ...state, ...data, filter: state.filter, presenting: state.presenting, activeTab: state.activeTab };
                renderAll();
                showTab(state.activeTab, true);
            });
        }

        async function exportExcel() {
            notify('⏳ Đang chuẩn bị báo cáo Pro v5.0...');
            try {
                const wb = new ExcelJS.Workbook();
                wb.creator = 'NKC Tournament Engine';
                wb.lastModifiedBy = 'Khang - Marketing';
                const s1 = wb.addWorksheet('1. BXH Vòng Bảng');
                s1.columns = [
                    { header: 'BẢNG', key: 'g', width: 10 },
                    { header: 'HẠNG', key: 'r', width: 8 },
                    { header: 'CẶP VĐV', key: 'n', width: 45 },
                    { header: 'THẮNG', key: 'w', width: 10 },
                    { header: 'H.SỐ', key: 'd', width: 10 },
                    { header: 'RATIO', key: 'rt', width: 12 }
                ];
                ['A', 'B', 'C', 'D'].forEach(g => {
                    getStats(g).forEach((t, i) => {
                        const row = s1.addRow({ g: 'Bảng ' + g, r: i + 1, n: t.fullName, w: t.wins, d: t.diff, rt: t.ratio });
                        if (i < 2) {
                            row.getCell('n').font = { bold: true, color: { argb: 'FF059669' } };
                            row.getCell('r').fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFECFDF5' } };
                        }
                    });
                    s1.addRow({});
                });
                const s2 = wb.addWorksheet('2. Nhật Ký Tỉ Số');
                s2.columns = [
                    { header: 'BẢNG', key: 'g', width: 8 },
                    { header: 'TRẬN', key: 'm', width: 10 },
                    { header: 'CẶP VĐV 1', key: 't1', width: 40 },
                    { header: 'TỈ SỐ', key: 's', width: 12 },
                    { header: 'CẶP VĐV 2', key: 't2', width: 40 }
                ];
                ['A', 'B', 'C', 'D'].forEach(g => {
                    state.schedule[g].forEach((m, idx) => s2.addRow({ g, m: 'Trận ' + (idx + 1), t1: m.p1.n, s: m.s1 !== '' ? `${m.s1} - ${m.s2}` : 'vs', t2: m.p2.n }));
                    s2.addRow({});
                });
                const s3 = wb.addWorksheet('3. Kết Quả Knock-out');
                s3.columns = [
                    { header: 'VÒNG ĐẤU', key: 'stage', width: 20 },
                    { header: 'ĐỘI 1', key: 't1', width: 45 },
                    { header: 'TỈ SỐ', key: 's', width: 12 },
                    { header: 'ĐỘI 2', key: 't2', width: 45 }
                ];
                const koData = [
                    { stage: 'Tứ Kết 1', ...state.ko.qf.qf1 },
                    { stage: 'Tứ Kết 2', ...state.ko.qf.qf2 },
                    { stage: 'Tứ Kết 3', ...state.ko.qf.qf3 },
                    { stage: 'Tứ Kết 4', ...state.ko.qf.qf4 },
                    { stage: 'Bán Kết 1', ...state.ko.sf.sf1 },
                    { stage: 'Bán Kết 2', ...state.ko.sf.sf2 },
                    { stage: 'CHUNG KẾT', ...state.ko.f.f1 }
                ];
                koData.forEach(m => {
                    const row = s3.addRow({ stage: m.stage, t1: m.t1 || '...', s: (m.s1 !== '' && m.s1 !== undefined) ? `${m.s1} - ${m.s2}` : 'Chưa đấu', t2: m.t2 || '...' });
                    if (m.stage === 'CHUNG KẾT') {
                        row.font = { bold: true };
                        row.eachCell(c => { c.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFFFF7ED' } } });
                    }
                });
                wb.eachSheet(sheet => {
                    const headerRow = sheet.getRow(1);
                    headerRow.font = { bold: true, color: { argb: 'FFFFFFFF' }, size: 11 };
                    headerRow.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF1E3A8A' } };
                    headerRow.alignment = { vertical: 'middle', horizontal: 'center' };
                });
                const buffer = await wb.xlsx.writeBuffer();
                saveAs(new Blob([buffer]), 'Pickleball_Report_v5_Final.xlsx');
                notify('✅ Đã xuất báo cáo Excel Pro thành công!');
            } catch (e) {
                console.error(e);
                notify('❌ Lỗi xuất file: ' + e.message);
            }
        }

        async function exportGroupExcel() {
            if (state.filter === 'ALL') {
                notify('⚠️ Hãy chọn Bảng A/B/C/D trước khi xuất Excel.');
                return;
            }

            const group = state.filter;
            notify(`⏳ Đang xuất Excel Bảng ${group}...`);

            try {
                const wb = new ExcelJS.Workbook();
                wb.creator = 'NKC Tournament Engine';
                wb.lastModifiedBy = 'Khang - Marketing';

                const s1 = wb.addWorksheet(`BXH Bảng ${group}`);
                s1.columns = [
                    { header: 'BẢNG', key: 'g', width: 10 },
                    { header: 'HẠNG', key: 'r', width: 8 },
                    { header: 'CẶP VĐV', key: 'n', width: 45 },
                    { header: 'THẮNG', key: 'w', width: 10 },
                    { header: 'H.SỐ', key: 'd', width: 10 },
                    { header: 'RATIO', key: 'rt', width: 12 }
                ];
                getStats(group).forEach((t, i) => {
                    const row = s1.addRow({ g: 'Bảng ' + group, r: i + 1, n: t.fullName, w: t.wins, d: t.diff, rt: t.ratio });
                    if (i < 2) {
                        row.getCell('n').font = { bold: true, color: { argb: 'FF059669' } };
                        row.getCell('r').fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FFECFDF5' } };
                    }
                });

                const s2 = wb.addWorksheet(`Nhật Ký Bảng ${group}`);
                s2.columns = [
                    { header: 'BẢNG', key: 'g', width: 8 },
                    { header: 'TRẬN', key: 'm', width: 10 },
                    { header: 'CẶP VĐV 1', key: 't1', width: 40 },
                    { header: 'TỈ SỐ', key: 's', width: 12 },
                    { header: 'CẶP VĐV 2', key: 't2', width: 40 }
                ];
                (state.schedule[group] || []).forEach((m, idx) => {
                    s2.addRow({
                        g: group,
                        m: 'Trận ' + (idx + 1),
                        t1: m.p1.n,
                        s: m.s1 !== '' ? `${m.s1} - ${m.s2}` : 'vs',
                        t2: m.p2.n
                    });
                });

                wb.eachSheet(sheet => {
                    const headerRow = sheet.getRow(1);
                    headerRow.font = { bold: true, color: { argb: 'FFFFFFFF' }, size: 11 };
                    headerRow.fill = { type: 'pattern', pattern: 'solid', fgColor: { argb: 'FF1E3A8A' } };
                    headerRow.alignment = { vertical: 'middle', horizontal: 'center' };
                });

                const buffer = await wb.xlsx.writeBuffer();
                saveAs(new Blob([buffer]), `Bang_${group}_BaoCao.xlsx`);
                notify(`✅ Đã xuất Excel Bảng ${group}!`);
            } catch (e) {
                console.error(e);
                notify('❌ Lỗi xuất file: ' + e.message);
            }
        }

        function showTab(t, isAuto = false) {
            state.activeTab = t;
            if (!isAuto && state.presenting) togglePresentation();
            document.querySelectorAll('.tab-content').forEach(e => e.classList.add('hidden'));
            document.getElementById('content-' + t).classList.remove('hidden');
            document.querySelectorAll('nav button').forEach(b => b.classList.remove('tab-active'));
            const activeBtn = document.getElementById('tab-' + t);
            if (activeBtn) activeBtn.classList.add('tab-active');
            if (t === 'standings' || t === 'final' || t === 'schedule') renderAll();
        }

        let modalAction = null;
        function showConfirm(title, msg, action) { document.getElementById('modal-title').innerText = title; document.getElementById('modal-msg').innerText = msg; modalAction = action; document.getElementById('confirm-modal').classList.remove('hidden'); document.getElementById('confirm-modal').classList.add('flex'); document.getElementById('modal-confirm-btn').onclick = () => { action(); closeConfirm(); }; }
        function closeConfirm() { document.getElementById('confirm-modal').classList.add('hidden'); }
        function notify(m) { const t = document.getElementById('toast'); t.innerText = m; t.classList.remove('translate-y-20'); setTimeout(() => t.classList.add('translate-y-20'), 3000); }
        function confirmReset() {
            if (!canManageTournament) {
                notify('🔒 Tài khoản member chỉ có quyền xem');
                return;
            }

            showConfirm('Xác nhận reset toàn bộ?', 'Hệ thống sẽ xóa toàn bộ điểm vòng bảng, nhánh knock-out và mở lại Top 8 từ đầu.', async () => {
                const data = await submitPost(`/tournaments/${state.tournament.id}/reset`);
                if (!data) return;
                state = { ...state, ...data, filter: state.filter, presenting: state.presenting, activeTab: state.activeTab };
                renderAll();
                showTab(state.activeTab, true);
                notify('✅ Đã reset toàn bộ điểm');
            });
        }

        window.onload = () => { renderFinalsStructure(); renderAll(); showTab('manage', true); };
    </script>
</body>

</html>