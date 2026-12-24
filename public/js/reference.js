(function () {
    'use strict';

    var TEMPLATES = [
        { id: 'S', name: 'Small', width: 30, height: 60 },
        { id: 'M', name: 'Medium', width: 40, height: 80 },
        { id: 'L', name: 'Large', width: 50, height: 100 },
        { id: 'XL', name: 'Extra Large', width: 60, height: 120 },
        { id: 'TL', name: 'Tall Label', width: 35, height: 80 }
    ];
    var TEMPLATE_KEY = 'label_template';

    var videoEl, cameraCard, statusBox, startBtn, stopBtn, cameraLabelEl;
    var cameraSelectEl, cameraResBadgeEl;
    var CAMERA_STORAGE_KEY = 'label_inspection_camera_id';
    var activeStream = null;

    var templateStep, scanStep, templateGrid, continueBtn, stepIndicator;
    var templateInfoEl, changeTemplateBtn;
    var selectedTemplate = null;
    var templateCards = {};

    // ===== Reference entry menu: Choose vs Create New =====
    var menuStep, chooseBtn, createNewBtn, backToMenuBtn;

    // ===== Choose Label Reference — Jalur B (Master-Detail Inspector per Set) =====
    // Sumber utama: GET /api/references (memiliki template_set_key, sheet_no, sheet_count lengkap).
    var choosePanel, chooseSearch,
        chooseWorkspace, chooseList, chooseSetCount,
        chooseInspectorPane, chooseInspectorEmpty, chooseInspectorBody,
        chooseInspTitle, chooseInspMeta, chooseInspStatus,
        chooseInspSheetTabs, chooseInspStage, chooseInspNote,
        chooseInspUseBtn, chooseInspPoolBtn, chooseInspEditOcrBtn, chooseInspRenameBtn, chooseInspDeleteBtn,
        choosePoolBar, choosePoolSummary,
        chooseLoading, chooseError, chooseEmpty,
        choosePrev, chooseNext, choosePageInfo, chooseBackBtn,
        chooseRefreshBtn, chooseRefreshIcon;
    var choosePage = 1, chooseTotalPages = 1, chooseTotal = 0, chooseQ = '';
    var CHOOSE_PER_PAGE = 50; // Muat cukup baris agar multi-lembar (hingga 16 baris/set) tetap lapang per halaman
    var chooseSearchTimer = null;
    var chooseAbort = null;
    var chooseBlobUrls = [];
    var chooseImageCache = {};    // refId -> objectUrl (cache selama panel terbuka agar pindah tab L1..L4 instan)
    var chooseImagePromises = {}; // refId -> Promise<string>
    var chooseSets = [];
    var chooseActivePool = { primary_set_key: null, set_keys: [], count: 0, max_pool: 10 };
    var chooseSelectedSetKey = null;
    var chooseInspActiveTab = '1'; // '1'..'N' | 'all'
    var chooseEditingRefId = null;
    var choosePollTimer = null;
    var choosePollAttempts = 0;
    var CHOOSE_POLL_MAX_ATTEMPTS = 25; // 25 attempts * 2.5s = ~60s
    var CHOOSE_POLL_INTERVAL_MS = 2500;
    // Delete card Choose: popup konfirmasi + hapus DB & daftar (fungsional CP-050).
    var deleteModal, deleteModalFiles, deleteModalError,
        deleteModalCancel, deleteModalConfirm, deleteModalBackdrop;
    var deleteTarget = null; // { files:[{label,name}], urls:[DELETE...] }
    var deleteBusy = false;
    // Popup nama reference label (STAGE-B: fungsional — nama dikirim via dualSaveBoth/saveToServer).
    var refnameModal, refnameModalTitle, refnameInput, refnameKeywordsWrap, refnameKeywordsInput, refnameError,
        refnameCancel, refnameConfirm, refnameBackdrop;
    var pendingRefName = null; // nama dari popup, dikirim sebagai field `name` (3..80, selaras FastAPI)
    var refnameRenameTarget = null; // null = mode simpan baru; { id, title } = mode rename dari Choose
    var refnameRenameBusy = false;
    var REFNAME_MIN_LEN = 3, REFNAME_MAX_LEN = 80;

    // ===== Guide overlay =====
    var guideCanvas, guideCtx, guideBadge, guideRange, guideValue;
    var GUIDE_PAD = 24;
    var GUIDE_RANGE_KEY = 'guide_frame_size_v2'; // v2: reset pref lama agar default baru 100% langsung berlaku
    var guideResizeTimer = null;
    var GUIDE_DEFAULT_SIZE = 100;
    var GUIDE_MIN_SIZE = 20, GUIDE_MAX_SIZE = 100;

    // ===== Capture =====
    var captureBtn, captureFeedbackEl, captureFlashEl;
    var captureFeedbackTimer = null;
    var CAPTURE_FEEDBACK_MS = 3000;

    // ===== Result =====
    var resultCard, resultImage, scanHeader;
    var resultInfoTemplate, resultInfoSize, resultInfoTime,
        resultInfoFilename, resultInfoResolution, resultInfoFilesize;
    var saveCaptureBtn, retakeBtn, resultFeedbackEl;
    var saveBtnIcon, saveBtnText, resultHelpText;
    var resultFeedbackTimer = null;
    var lastCapture = null;

    // ===== Test Signal (DEPRECATED — auto OCR now) =====
    var testCaptureBtn, testBtnIcon, testBtnText, testFeedbackEl;
    var testFeedbackTimer = null;

    // ===== Auto OCR on Capture =====
    var pendingOcrData = null;
    var isOcrProcessing = false;
    var activeOcrFilename = null; // CP-016: filename yang sedang diproses (anti stale)
    var activeOcrAbort = null;    // CP-016: AbortController untuk fetch preview
    var retakeCleanupTimer = null;

    // ===== OCR Panel (Hybrid PUSH + PULL) =====
    var ocrPanel, ocrLoading, ocrLoadingSeconds, ocrCleanedWrapper, ocrCleanedTextEl,
        ocrRawWrapper, ocrRawTextEl, ocrMeta, ocrEngineEl, ocrTimeEl, ocrProcessedAtEl,
        ocrLinesCountEl, ocrStatusBadge, ocrErrorEl;
    var ocrPollTimer = null;
    var ocrLoadingTimer = null;
    var ocrStartTime = null;
    var OCR_POLL_INTERVAL_MS = 1800;
    // FIX timeout Label 1/2 (2026-10-06): OCR nyata 60-90s, 14x3s=42s selalu kalah.
    // Baru 40x3s=120s. Habis 120s tampilkan "masih processing, klik Cek Lagi", bukan failed.
    var OCR_POLL_MAX_ATTEMPTS = 40;

    // ===== Loading / Success =====
    var loadingOverlay, loadingText, successOverlay, backToScanBtn;
    var successTitleEl, successDescEl;

    // ===== DUAL-SIDE Front+Back (2 tahap, tanpa migration) =====
    // Kontrak: 2x POST /api/references + 2x POST /api/ocr/preview, filename 1 basis stamp + -front/-back.
    var dualSide = 'front'; // 'front' | 'back' | 'done'
    var dualSheetCount = 1; // 1..4 lembar per template
    var dualCurrentSheet = 1; // 1..dualSheetCount
    var dualSetKey = null; // 'TSET-YYYYMMDD-HHMMSS' saat dualSheetCount > 1
    var dualSheets = {}; // snapshot state per nomor lembar
    var dualSheetStepperWrapEl, dualSheetStepperEl, dualSheetProgressLabelEl,
        dualPrevSheetBtnEl, dualNextSheetBtnEl, dualNextSheetTextEl;
    var REF_DRAFT_DB_NAME = 'label_inspection_ref_drafts';
    var REF_DRAFT_STORE = 'drafts';
    var REF_DRAFT_TTL_MS = 24 * 60 * 60 * 1000;
    var refDraftBannerEl, refDraftInfoEl, refDraftRestoreBtnEl, refDraftDiscardBtnEl, refDraftStatusPillEl;
    var refPendingDraft = null;
    var refDraftSaveTimer = null;
    var refDraftRestoring = false;
    var dualBaseStamp = null;
    var lastCaptureFront = null, lastCaptureBack = null;
    var pendingOcrFront = null, pendingOcrBack = null;
    var dualFrontDone = false, dualBackDone = false;
    var dualRefIdFront = null, dualRefIdBack = null;
    var dualStep1El, dualStep2El, dualStepSaveEl, dualStageInfoEl, dualSideBadgeEl,
        dualFrontMiniEl, dualFrontThumbEl, dualFrontMetaEl, dualFrontOcrEl,
        dualRetakeFrontEl, dualNextToBackEl, dualMiniFeedbackEl,
        dualResultCardEl, dualFrontImgEl, dualBackImgEl,
        dualFrontTextEl, dualBackTextEl, dualFrontBadgeEl, dualBackBadgeEl,
        dualResultMetaEl, dualSaveBtnEl, dualSaveBtnTextEl, dualSaveFeedbackEl,
        dualRetakeFront2El, dualRetakeBack2El, captureBtnTextEl,
        dualBackLoadingEl, dualBackThumbEl, dualBackLoadingFileEl, dualBackLoadingSecsEl;
    var dualOcrAbortFront = null, dualOcrAbortBack = null;
    var dualBackLoadingTimer = null, dualBackLoadingStart = 0;
    // ===== Manual rotate preview (default horizontal, OCR eksplisit via Proses) =====
    // Base canvas horizontal per sisi + derajat 0/90/180/270. Blob final selalu sama dengan preview terlihat.
    var dualBaseFront = null, dualDegFront = 0, dualBusyFront = false;
    var dualBaseBack = null, dualDegBack = 0, dualBusyBack = false;
    var singleBase = null, singleDeg = 0, singleBusy = false;
    var dualRotateFrontLeftEl, dualRotateFrontRightEl, dualRotateFrontDegEl, dualProcessFrontEl,
        dualBackMiniEl, dualBackPreviewEl, dualBackMetaEl, dualBackOcrEl,
        dualRotateBackLeftEl, dualRotateBackRightEl, dualRotateBackDegEl, dualProcessBackEl,
        dualRetakeBackEl, dualBackFeedbackEl, dualNextToResultEl,
        dualRotateResFrontLeftEl, dualRotateResFrontRightEl, dualRotateResFrontDegEl, dualReprocessFrontEl,
        dualRotateResBackLeftEl, dualRotateResBackRightEl, dualRotateResBackDegEl, dualReprocessBackEl,
        resultRotateLeftEl, resultRotateRightEl, resultRotateDegEl, resultProcessOcrEl;
    var dualProcessAllBtnEl, dualProcessAllFeedbackEl, dualProcessAllTextEl;
    // ===== Auto-crop split: 1 sisi panjang -> Label 1 + Label 2 (OCR + simpan per belahan) =====
    var splitFrontA = null, splitFrontB = null, splitBackA = null, splitBackB = null;
    var ocrFront1 = null, ocrFront2 = null, ocrBack1 = null, ocrBack2 = null;
    var doneFront1 = false, doneFront2 = false, doneBack1 = false, doneBack2 = false;
    var refFront1 = null, refFront2 = null, refBack1 = null, refBack2 = null;
    var splitAbortFront1 = null, splitAbortFront2 = null, splitAbortBack1 = null, splitAbortBack2 = null;
    var dualSplitRev = { front: 0, back: 0 };
    var dualSideDoneCallbacks = { front: null, back: null };
    var frontSplitWrapEl, frontSplitImg1El, frontSplitMeta1El, frontSplitBadge1El, frontSplitOcr1El,
        frontSplitImg2El, frontSplitMeta2El, frontSplitBadge2El, frontSplitOcr2El,
        backSplitWrapEl, backSplitImg1El, backSplitMeta1El, backSplitBadge1El, backSplitOcr1El,
        backSplitImg2El, backSplitMeta2El, backSplitBadge2El, backSplitOcr2El,
        frontAdjustEl, backAdjustEl,
        frontSingleEl, backSingleEl, frontReviewImgEl, backReviewImgEl,
        frontTab1El, frontTab2El, frontOcrViewEl, frontCheck1El, frontCheck2El,
        backTab1El, backTab2El, backOcrViewEl, backCheck1El, backCheck2El,
        frontOcrToggleEl, frontOcrBodyEl, backOcrToggleEl, backOcrBodyEl,
        resFrontImg1El, resFrontBadge1El, resFrontText1El, resFrontImg2El, resFrontBadge2El, resFrontText2El,
        resBackImg1El, resBackBadge1El, resBackText1El, resBackImg2El, resBackBadge2El, resBackText2El;

    function showStatus(message, type) {
        if (!statusBox) return;
        statusBox.textContent = message || '';
        statusBox.className = 'mt-4 p-4 rounded-xl text-sm ' + (type === 'error'
            ? 'bg-sky-50 border border-sky-200 text-sky-600'
            : 'bg-[#E9ECEF] border border-[#6C757D]/30 text-[#212529]');
    }

    function populateCameraSelect(currentDeviceId) {
        if (!navigator.mediaDevices || !navigator.mediaDevices.enumerateDevices || !cameraSelectEl) return;

        navigator.mediaDevices.enumerateDevices().then(function (devices) {
            var videoDevices = devices.filter(function (d) { return d.kind === 'videoinput'; });
            cameraSelectEl.innerHTML = '';

            if (videoDevices.length === 0) {
                var emptyOpt = document.createElement('option');
                emptyOpt.value = '';
                emptyOpt.textContent = 'Tidak ada kamera terdeteksi';
                cameraSelectEl.appendChild(emptyOpt);
                return;
            }

            var savedId = null;
            try { savedId = localStorage.getItem(CAMERA_STORAGE_KEY); } catch (e) { }
            var targetId = currentDeviceId || savedId;
            var found = false;

            videoDevices.forEach(function (device, idx) {
                var opt = document.createElement('option');
                opt.value = device.deviceId;
                opt.textContent = device.label || ('Kamera ' + (idx + 1));
                if (targetId && device.deviceId === targetId) {
                    opt.selected = true;
                    found = true;
                }
                cameraSelectEl.appendChild(opt);
            });

            if (!found && videoDevices.length > 0) {
                cameraSelectEl.selectedIndex = 0;
            }
        }).catch(function (err) {
            console.warn('Gagal membaca daftar kamera:', err);
        });
    }

    function updateCameraResolutionBadge() {
        if (!cameraResBadgeEl) return;
        var w = (videoEl && videoEl.videoWidth) ? videoEl.videoWidth : 0;
        var h = (videoEl && videoEl.videoHeight) ? videoEl.videoHeight : 0;
        if ((!w || !h) && activeStream) {
            var track = activeStream.getVideoTracks()[0];
            if (track && track.getSettings) {
                var s = track.getSettings();
                w = s.width || 0;
                h = s.height || 0;
            }
        }
        if (w && h) {
            cameraResBadgeEl.textContent = 'Resolusi: ' + w + ' × ' + h + ' px';
            cameraResBadgeEl.classList.remove('hidden');
        } else {
            cameraResBadgeEl.classList.add('hidden');
        }
    }

    function stopCamera() {
        if (activeStream) {
            activeStream.getTracks().forEach(function (track) { track.stop(); });
            activeStream = null;
        }
        if (videoEl) videoEl.srcObject = null;
        if (cameraCard) cameraCard.classList.add('hidden');
        if (startBtn) startBtn.classList.remove('hidden');
        if (statusBox) statusBox.textContent = '';
        if (cameraResBadgeEl) cameraResBadgeEl.classList.add('hidden');
    }

    function startCamera(preferredDeviceId, isRetry) {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            showStatus('Camera is not supported on this browser or the connection is not secure (HTTPS/localhost required).', 'error');
            return;
        }

        var savedDeviceId = null;
        try { savedDeviceId = localStorage.getItem(CAMERA_STORAGE_KEY); } catch (e) { }
        var targetDeviceId = preferredDeviceId || savedDeviceId;

        startBtn.disabled = true;
        showStatus('Requesting camera...', 'info');

        var videoConstraints = {
            width: { ideal: 3840, min: 640 },
            height: { ideal: 2160, min: 480 }
        };

        if (targetDeviceId) {
            videoConstraints.deviceId = { exact: targetDeviceId };
        } else {
            videoConstraints.facingMode = { ideal: 'environment' };
        }

        navigator.mediaDevices.getUserMedia({
            video: videoConstraints,
            audio: false
        }).then(function (stream) {
            activeStream = stream;
            videoEl.srcObject = stream;
            cameraCard.classList.remove('hidden');
            startBtn.classList.add('hidden');
            startBtn.disabled = false;

            var track = stream.getVideoTracks()[0];
            var settings = (track && track.getSettings) ? track.getSettings() : {};
            var activeDeviceId = settings.deviceId || targetDeviceId;
            if (activeDeviceId) {
                try { localStorage.setItem(CAMERA_STORAGE_KEY, activeDeviceId); } catch (e) { }
            }

            if (cameraLabelEl) {
                cameraLabelEl.textContent = track && track.label ? track.label : 'Camera active';
            }

            populateCameraSelect(activeDeviceId);
            updateCameraResolutionBadge();

            statusBox.textContent = '';
            statusBox.className = 'hidden';

            drawGuide();
        }).catch(function (error) {
            if (targetDeviceId && !isRetry && (error.name === 'OverconstrainedError' || error.name === 'NotFoundError' || error.name === 'AbortError')) {
                try { localStorage.removeItem(CAMERA_STORAGE_KEY); } catch (e) { }
                console.warn('Kamera pilihan tidak tersedia, fallback ke kamera default...');
                return startCamera(null, true);
            }

            stopCamera();
            startBtn.disabled = false;

            var message = 'Unable to start the camera. Please try again.';
            if (error.name === 'NotAllowedError' || error.name === 'SecurityError') {
                message = 'Camera access was denied. Allow camera permission and try again.';
            } else if (error.name === 'NotFoundError' || error.name === 'OverconstrainedError') {
                message = 'No camera device was found on this system.';
            } else if (error.name === 'NotReadableError') {
                message = 'The camera is already in use by another application.';
            }

            showStatus(message, 'error');
        });
    }

    function svgShape(t) {
        var stage = 40;
        var scale = 60 / 120;
        var w = Math.round(t.width * scale * 10) / 10;
        var h = Math.round(t.height * scale * 10) / 10;
        var x = (stage - w) / 2;
        var y = (60 - h) / 2;

        return '<svg viewBox="0 0 40 60" class="w-14 h-16 text-sky-600">' +
            '<rect x="' + x + '" y="' + y + '" width="' + w + '" height="' + h + '" rx="2" ' +
            'fill="rgba(2,132,199,0.08)" stroke="currentColor" stroke-width="1.5"/>' +
            '<line x1="0" y1="30" x2="40" y2="30" stroke="currentColor" stroke-width="0.5" stroke-dasharray="2 3" opacity="0.5"/>' +
            '<line x1="20" y1="0" x2="20" y2="60" stroke="currentColor" stroke-width="0.5" stroke-dasharray="2 3" opacity="0.5"/>' +
            '</svg>';
    }

    function onTemplateSelect(t) {
        selectedTemplate = t;

        Object.keys(templateCards).forEach(function (key) {
            var card = templateCards[key];
            var active = key === t.id;
            card.classList.toggle('border-sky-600', active);
            card.classList.toggle('bg-[#F8F9FA]', active);
            card.classList.toggle('ring-2', active);
            card.classList.toggle('ring-sky-500', active);
            card.classList.toggle('border-[#6C757D]/20', !active);
            card.classList.toggle('bg-[#E9ECEF]', !active);
            card.setAttribute('aria-pressed', active ? 'true' : 'false');

            var check = card.querySelector('.template-check');
            if (check) check.classList.toggle('hidden', !active);

            var badge = card.querySelector('.template-badge');
            if (badge) badge.classList.toggle('bg-sky-100', active);
            if (badge) badge.classList.toggle('text-sky-600', active);
        });

        if (continueBtn) continueBtn.disabled = false;
    }

    function persistSelection() {
        if (!selectedTemplate) return;
        sessionStorage.setItem(TEMPLATE_KEY, JSON.stringify(selectedTemplate));
    }

    function loadSelection() {
        try {
            var raw = sessionStorage.getItem(TEMPLATE_KEY);
            if (!raw) return null;
            var parsed = JSON.parse(raw);
            if (!parsed || parsed.id === undefined) return null;

            var match = TEMPLATES.filter(function (t) { return t.id === parsed.id; })[0];
            return match || null;
        } catch (e) {
            return null;
        }
    }

    function renderTemplates() {
        templateGrid.innerHTML = '';

        TEMPLATES.forEach(function (t) {
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.setAttribute('data-template', t.id);
            btn.setAttribute('aria-pressed', 'false');
            btn.className = [
                'group relative flex flex-col items-center justify-center gap-2 ',
                'bg-[#E9ECEF] border-2 border-[#6C757D]/20 rounded-2xl p-4 ',
                'cursor-pointer transition-all duration-200 ',
                'hover:border-sky-400 hover:shadow-md ',
                'focus:outline-none focus:ring-2 focus:ring-sky-300'
            ].join('');

            btn.innerHTML =
                svgShape(t) +
                '<span class="template-badge inline-flex px-2.5 py-0.5 rounded-md bg-[#F8F9FA] border border-[#6C757D]/20 text-xs font-bold text-[#6C757D]">' + t.id + '</span>' +
                '<span class="text-sm font-semibold text-[#212529]">' + t.name + '</span>' +
                '<span class="text-xs text-[#6C757D]">' + t.width + ' \u00d7 ' + t.height + ' mm</span>' +
                '<svg class="template-check hidden absolute top-3 right-3 w-5 h-5 text-sky-600" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">' +
                '<path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>' +
                '</svg>';

            btn.addEventListener('click', function () { onTemplateSelect(t); });
            templateGrid.appendChild(btn);
            templateCards[t.id] = btn;
        });
    }

    function goToSelectStep() {
        showReferenceMenu();
    }

    function showReferenceMenu() {
        if (typeof stopCamera === 'function') { try { stopCamera(); } catch (e) { } }
        abortChooseFetch();
        if (menuStep) menuStep.classList.remove('hidden');
        if (templateStep) templateStep.classList.add('hidden');
        if (scanStep) scanStep.classList.add('hidden');
        if (typeof hideChoosePanel === 'function') hideChoosePanel();
        if (window.ManualReferenceUI && typeof window.ManualReferenceUI.hide === 'function') {
            window.ManualReferenceUI.hide();
        }
        if (stepIndicator) stepIndicator.textContent = 'Start';
        try { if (typeof dualResetAll === 'function') dualResetAll(); } catch (e) { }
    }

    function showTemplateStep() {
        goToScanStep();
    }

    function backToMenuFromScan() {
        if (typeof stopCamera === 'function') { try { stopCamera(); } catch (e) { } }
        abortChooseFetch();
        if (scanStep) scanStep.classList.add('hidden');
        if (templateStep) templateStep.classList.add('hidden');
        if (typeof hideChoosePanel === 'function') hideChoosePanel();
        if (menuStep) menuStep.classList.remove('hidden');
        if (stepIndicator) stepIndicator.textContent = 'Start';
        try { if (typeof dualResetAll === 'function') dualResetAll(); } catch (e) { }
    }

    function goToScanStep() {
        if (!selectedTemplate) {
            selectedTemplate = { id: 'AUTO', name: 'Auto-Detected', width: 35, height: 90 };
        }

        persistSelection();
        if (templateInfoEl) {
            templateInfoEl.textContent = 'Mode: Auto-Detect Label';
        }
        updateGuideBadge();
        if (menuStep) menuStep.classList.add('hidden');
        if (templateStep) templateStep.classList.add('hidden');
        if (typeof hideChoosePanel === 'function') hideChoosePanel();
        if (window.ManualReferenceUI && typeof window.ManualReferenceUI.hide === 'function') {
            window.ManualReferenceUI.hide();
        }
        if (scanStep) scanStep.classList.remove('hidden');
        if (stepIndicator) stepIndicator.textContent = 'Live Scan';
        try { if (typeof dualResetAll === 'function') dualResetAll(); } catch (e) { }
        try { if (typeof dualApplyStageToCamera === 'function') dualApplyStageToCamera(); } catch (e) { }
        if (scanHeader) scanHeader.classList.remove('hidden');
        try { startCamera(); } catch (e) { }
    }

    // ===== Guide overlay =====

    function initGuideElements() {
        guideCanvas = document.getElementById('guide-overlay');
        guideBadge = document.getElementById('guide-size-badge');
        guideRange = document.getElementById('guide-size-range');
        guideValue = document.getElementById('guide-size-value');
        if (guideCanvas) guideCtx = guideCanvas.getContext('2d');
    }

    function loadGuideSize() {
        try {
            var v = parseInt(sessionStorage.getItem(GUIDE_RANGE_KEY), 10);
            if (v >= GUIDE_MIN_SIZE && v <= GUIDE_MAX_SIZE) return v;
        } catch (e) { }
        return GUIDE_DEFAULT_SIZE;
    }

    function persistGuideSize(v) {
        try { sessionStorage.setItem(GUIDE_RANGE_KEY, String(v)); } catch (e) { }
    }

    // Area video yang benar-benar terlihat (object-contain letterbox)
    function getContentRect() {
        var cw = videoEl.clientWidth, ch = videoEl.clientHeight;
        var vw = videoEl.videoWidth, vh = videoEl.videoHeight;
        if (!cw || !ch || !vw || !vh) return null;
        var scale = Math.min(cw / vw, ch / vh);
        var w = vw * scale, h = vh * scale;
        return { x: (cw - w) / 2, y: (ch - h) / 2, w: w, h: h };
    }

    // Dimensi guide: horizontal 2x untuk scan bolak-balik 2 sisi dalam 1 frame (Create New).
    // Master tegak (mis. TL 35 x 80 mm) -> Guide horizontal 160 x 35 mm -> 16 x 3.5 cm.
    // Rumus acuan planning/reference_guide_horizontal_double_length.md:
    // lebar guide = tinggi master x 2, tinggi guide = lebar master.
    function guideEffectiveDims() {
        if (!selectedTemplate) return null;
        var mmW = selectedTemplate.height * 2;
        var mmH = selectedTemplate.width;
        return { mmW: mmW, mmH: mmH, cmW: mmW / 10, cmH: mmH / 10 };
    }

    // Posisi & ukuran kotak guide (auto-fit, horizontal 2x)
    function getGuideBox(content) {
        var dims = guideEffectiveDims();
        if (!dims) return null;
        var cmW = dims.cmW;
        var cmH = dims.cmH;
        var availW = content.w - GUIDE_PAD * 2;
        var availH = content.h - GUIDE_PAD * 2;
        var base = Math.min(availW / cmW, availH / cmH);
        // FIX-GUIDE-SLIDER: validasi live DOM, fallback default bila NaN/di luar 20-100
        var _rawSize = guideRange ? parseInt(guideRange.value, 10) : NaN;
        var size = (_rawSize >= GUIDE_MIN_SIZE && _rawSize <= GUIDE_MAX_SIZE) ? _rawSize : GUIDE_DEFAULT_SIZE;
        var pxPerCm = base * (size / 100);
        var w = cmW * pxPerCm, h = cmH * pxPerCm;
        return {
            x: content.x + (content.w - w) / 2,
            y: content.y + (content.h - h) / 2,
            w: w, h: h, cmW: cmW, cmH: cmH
        };
    }

    function roundedRectPath(ctx, x, y, w, h, r) {
        ctx.beginPath();
        ctx.moveTo(x + r, y);
        ctx.arcTo(x + w, y, x + w, y + h, r);
        ctx.arcTo(x + w, y + h, x, y + h, r);
        ctx.arcTo(x, y + h, x, y, r);
        ctx.arcTo(x, y, x + w, y, r);
        ctx.closePath();
    }

    function drawLabelPill(ctx, text, cx, cy) {
        ctx.font = '600 12px ui-sans-serif, system-ui, sans-serif';
        var tw = ctx.measureText(text).width;
        var w = tw + 16, h = 20;
        roundedRectPath(ctx, cx - w / 2, cy - h / 2, w, h, h / 2);
        ctx.fillStyle = 'rgba(33,37,41,0.75)';
        ctx.fill();
        ctx.fillStyle = '#F8F9FA';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(text, cx, cy + 0.5);
    }

    function drawGuide() {
        if (!guideCtx || !guideCanvas) return;
        var cw = videoEl ? videoEl.clientWidth : (guideCanvas.width || 0);
        var ch = videoEl ? videoEl.clientHeight : (guideCanvas.height || 0);
        if (cw && ch) {
            guideCtx.clearRect(0, 0, cw, ch);
        }
    }

    function updateGuideBadge() {
        if (!guideBadge) return;
        guideBadge.textContent = 'Auto-Detect';
    }

    function onGuideResize() {
        clearTimeout(guideResizeTimer);
        guideResizeTimer = setTimeout(drawGuide, 150);
    }

    // ===== Capture =====

    function buildCaptureFilename(dateParam) {
        var d = dateParam || new Date();
        function p(n) { return (n < 10 ? '0' : '') + n; }
        var stamp = '' + d.getFullYear() + p(d.getMonth() + 1) + p(d.getDate()) +
            '-' + p(d.getHours()) + p(d.getMinutes()) + p(d.getSeconds());
        return 'label-ref-' + (selectedTemplate ? selectedTemplate.id.toLowerCase() : 'auto') + '-' + stamp + '.png';
    }

    function showCaptureFeedback(message, isError) {
        if (!captureFeedbackEl) return;
        captureFeedbackEl.textContent = message;
        captureFeedbackEl.className = 'text-xs font-medium ' +
            (isError ? 'text-red-600' : 'text-sky-600');
        clearTimeout(captureFeedbackTimer);
        captureFeedbackTimer = setTimeout(function () {
            if (captureFeedbackEl) captureFeedbackEl.textContent = '';
        }, CAPTURE_FEEDBACK_MS);
    }

    function flashEffect() {
        if (!captureFlashEl) return;
        captureFlashEl.classList.remove('opacity-0');
        setTimeout(function () {
            if (captureFlashEl) captureFlashEl.classList.add('opacity-0');
        }, 150);
    }

    // ===== Result =====

    function downloadBlob(blob, filename) {
        var url = URL.createObjectURL(blob);
        var link = document.createElement('a');
        link.href = url;
        link.download = filename;
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
        setTimeout(function () { URL.revokeObjectURL(url); }, 1000);
    }

    function formatDateTime(d) {
        function p(n) { return (n < 10 ? '0' : '') + n; }
        var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun',
            'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        return months[d.getMonth()] + ' ' + d.getDate() + ', ' + d.getFullYear() +
            ' \u00b7 ' + p(d.getHours()) + ':' + p(d.getMinutes()) + ':' + p(d.getSeconds());
    }

    // Helper khusus card Choose: format tanggal capture "18 Sep 2026 · 14:05:22".
    // Input kosong/null -> '-'; parsing gagal -> string asli (jangan error).
    // (formatDateTime di atas JANGAN diubah — dipakai alur capture.)
    function formatChooseDate(v) {
        if (v === undefined || v === null || v === '') return '-';
        var d = (v instanceof Date) ? v : new Date(v);
        if (isNaN(d.getTime())) return String(v);
        function p2(n) { return (n < 10 ? '0' : '') + n; }
        var months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun',
            'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        return p2(d.getDate()) + ' ' + months[d.getMonth()] + ' ' + d.getFullYear() +
            ' · ' + p2(d.getHours()) + ':' + p2(d.getMinutes()) + ':' + p2(d.getSeconds());
    }

    function formatBytes(bytes) {
        if (bytes >= 1024 * 1024) return (bytes / (1024 * 1024)).toFixed(2) + ' MB';
        if (bytes >= 1024) return (bytes / 1024).toFixed(1) + ' KB';
        return bytes + ' B';
    }

    function discardLastCapture() {
        if (lastCapture && lastCapture.url) {
            try { URL.revokeObjectURL(lastCapture.url); } catch (e) { }
        }
        lastCapture = null;
    }

    function showResultFeedback(message, isError) {
        if (!resultFeedbackEl) return;
        resultFeedbackEl.textContent = message;
        resultFeedbackEl.className = 'text-xs font-medium ' +
            (isError ? 'text-red-600' : 'text-sky-600');
        clearTimeout(resultFeedbackTimer);
        resultFeedbackTimer = setTimeout(function () {
            if (resultFeedbackEl) resultFeedbackEl.textContent = '';
        }, CAPTURE_FEEDBACK_MS);
    }

    function enterResultState() {
        stopCamera();
        if (scanHeader) scanHeader.classList.add('hidden');
        if (cameraCard) cameraCard.classList.add('hidden');
        if (resultCard) resultCard.classList.remove('hidden');
    }

    function retakeCapture() {
        var oldFilename = lastCapture ? lastCapture.filename : (activeOcrFilename || '');

        // 1. Abort poll & preview (single flight, anti stale)
        if (activeOcrAbort) { try { activeOcrAbort.abort(); } catch (e) { } activeOcrAbort = null; }
        clearOcrPolling();
        isOcrProcessing = false;
        activeOcrFilename = null;

        // 2. Panggil backend cleanup (best effort, jangan block UI) — hapus pending DB + external file
        if (oldFilename) {
            var token = '';
            try { token = sessionStorage.getItem('label_inspection_token'); } catch (e) { }
            if (token) {
                fetch('/api/ocr/retake-cleanup', {
                    method: 'POST',
                    headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ filename: oldFilename })
                }).then(function (r) { return r.json(); })
                    .then(function (d) { console.log('[OCR] retake cleanup:', d); })
                    .catch(function (e) { console.warn('[OCR] cleanup failed', e); });
            }
        }

        // 3. Reset state seperti sebelumnya
        pendingOcrData = null;
        discardLastCapture();
        singleBase = null; singleDeg = 0; singleBusy = false;
        try { singleUpdateRotateUI(); } catch (e) { }
        try { singleSetRotateBusy(false); } catch (e) { }
        hideOcrPanel();
        if (ocrPanel) ocrPanel.removeAttribute('data-filename');
        if (resultCard) resultCard.classList.add('hidden');
        if (scanHeader) scanHeader.classList.remove('hidden');
        if (saveCaptureBtn) saveCaptureBtn.disabled = true;
        if (saveBtnText) saveBtnText.textContent = 'Simpan Reference';
        if (resultFeedbackEl) resultFeedbackEl.textContent = '';
        startCamera();
    }

    function onSaveCapture() {
        if (!lastCapture || !lastCapture.blob) {
            showResultFeedback('No capture to save.', true);
            return;
        }
        saveToServer();
    }

    function showLoading(message) {
        if (loadingOverlay) loadingOverlay.classList.remove('hidden');
        if (loadingText) loadingText.textContent = message || 'Menyimpan reference...';
    }

    function hideLoading() {
        if (loadingOverlay) loadingOverlay.classList.add('hidden');
    }

    function showSuccess() {
        if (successOverlay) successOverlay.classList.remove('hidden');
    }

    function hideSuccess() {
        if (successOverlay) successOverlay.classList.add('hidden');
    }

    function setSaveBusy(busy) {
        if (saveCaptureBtn) saveCaptureBtn.disabled = busy;
        if (retakeBtn) retakeBtn.disabled = busy;
    }

    function resetSaveButton() {
        if (saveBtnIcon) {
            saveBtnIcon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" d="M12 3v12m0 0l-4-4m4 4l4-4M5 21h14"/>';
        }
        if (saveBtnText) saveBtnText.textContent = 'Simpan Reference';
    }

    // ===== Test Signal =====

    function setTestBusy(busy) {
        if (testCaptureBtn) testCaptureBtn.disabled = busy;
        if (saveCaptureBtn) saveCaptureBtn.disabled = busy;
        if (retakeBtn) retakeBtn.disabled = busy;
    }

    function showTestFeedback(message, isError) {
        if (!testFeedbackEl) return;
        testFeedbackEl.textContent = message;
        testFeedbackEl.className = 'text-xs font-medium ' +
            (isError ? 'text-[#E04438]' : 'text-[#6C757D]');
        clearTimeout(testFeedbackTimer);
        testFeedbackTimer = setTimeout(function () {
            if (testFeedbackEl) testFeedbackEl.textContent = '';
        }, 5000);
    }

    function resetTestButton() {
        if (testBtnIcon) {
            testBtnIcon.innerHTML = '<path stroke-linecap="round" stroke-linejoin="round" d="M13 10V3L4 14h7v7l9-11h-7z"/>';
        }
        if (testBtnText) testBtnText.textContent = 'Test';
    }

    // ===== Auto OCR on Capture — AKTIF (2026-09-11 / REVERT OCR MODE) =====
    // Alur: Capture Label → POST /api/ocr/preview → FastAPI OCR → raw teks tampil
    // di panel OCR Result + console browser → Simpan Reference (image + OCR) → /check.
    function triggerAutoOcr() {
        if (!lastCapture || !lastCapture.blob) return;
        if (isOcrProcessing && activeOcrAbort) {
            try { activeOcrAbort.abort(); } catch (e) { }
        }

        pendingOcrData = null;
        isOcrProcessing = true;
        activeOcrFilename = lastCapture.filename;
        // AbortController untuk bisa abort saat retake
        try {
            activeOcrAbort = (typeof AbortController !== 'undefined') ? new AbortController() : null;
        } catch (e) { activeOcrAbort = null; }

        if (saveCaptureBtn) saveCaptureBtn.disabled = true;
        if (saveBtnText) saveBtnText.textContent = 'Processing OCR...';

        showOcrPanel();
        setOcrLoading(true);
        if (ocrPanel) ocrPanel.setAttribute('data-filename', activeOcrFilename);
        showResultFeedback('Memproses OCR...', false);

        var token = '';
        try { token = sessionStorage.getItem('label_inspection_token'); } catch (e) { }
        if (!token) {
            renderOcrError('Sesi telah berakhir. Silakan login kembali.');
            isOcrProcessing = false;
            activeOcrFilename = null;
            activeOcrAbort = null;
            if (saveBtnText) saveBtnText.textContent = 'Simpan Reference';
            return;
        }

        var fd = new FormData();
        fd.append('image', lastCapture.blob, lastCapture.filename);
        fd.append('template_id', lastCapture.templateId);
        fd.append('template_name', lastCapture.templateName);
        fd.append('template_width', lastCapture.widthCm * 10);
        fd.append('template_height', lastCapture.heightCm * 10);
        fd.append('filename', lastCapture.filename);
        fd.append('resolution_w', lastCapture.widthPx);
        fd.append('resolution_h', lastCapture.heightPx);
        fd.append('filesize', lastCapture.filesize);

        var capturedFilename = lastCapture.filename;
        var fetchOpts = {
            method: 'POST',
            headers: { 'Authorization': 'Bearer ' + token },
            body: fd
        };
        if (activeOcrAbort && activeOcrAbort.signal) fetchOpts.signal = activeOcrAbort.signal;

        fetch('/api/ocr/preview', fetchOpts).then(function (res) {
            if (res.status === 401) {
                try { sessionStorage.removeItem('label_inspection_token'); } catch (e) { }
                throw new Error('UNAUTHORIZED');
            }
            if (res.status === 429) throw new Error('RATE_LIMITED');
            if (!res.ok) return res.json().then(function (d) { throw new Error(d.message || 'Server error'); });
            return res.json();
        }).then(function (data) {
            console.log('[OCR Preview] Response:', data);

            var syncOcr = null;
            if (data && data.data && data.data.cleaned_text) syncOcr = data.data;
            else if (data && data.cleaned_text) syncOcr = data;

            if (syncOcr && syncOcr.cleaned_text) {
                // GUARD: hanya render jika masih filename aktif (anti stale)
                var syncFn = syncOcr.original_filename || syncOcr.filename || capturedFilename;
                if (activeOcrFilename && syncFn && syncFn !== activeOcrFilename) {
                    console.warn('[OCR] stale sync ignored', { expected: activeOcrFilename, got: syncFn });
                    return;
                }
                if (lastCapture && syncFn && syncFn !== lastCapture.filename) {
                    console.warn('[OCR] stale vs lastCapture ignored (sync)', { lastCapture: lastCapture.filename, got: syncFn });
                    return;
                }
                pendingOcrData = syncOcr;
                renderOcrResult(syncOcr);
                isOcrProcessing = false;
                activeOcrAbort = null;
                if (saveCaptureBtn) saveCaptureBtn.disabled = false;
                if (saveBtnText) saveBtnText.textContent = 'Simpan Reference';
                showResultFeedback('OCR selesai \u2014 siap disimpan', false);
                return;
            }

            // Guard empty dari preview (Fix A): status empty → jangan poll, langsung error
            if (data && (data.status === 'empty' || (data.data && (data.data.ocr_status === 'empty' || data.data.status === 'empty')))) {
                renderOcrError('OCR kosong — gambar terlalu gelap atau kontras rendah. Coba Retake dengan pencahayaan lebih terang.');
                showResultFeedback('OCR kosong — coba Retake', true);
                isOcrProcessing = false;
                activeOcrAbort = null;
                if (saveCaptureBtn) saveCaptureBtn.disabled = true;
                if (saveBtnText) saveBtnText.textContent = 'OCR Kosong — Retake Diperlukan';
                return;
            }

            if (data && (data.status === 'processing' || (data.data && data.data.ocr_status === 'processing'))) {
                showResultFeedback('Terkirim \u2014 menunggu OCR (webhook)...', false);
                if (saveBtnText) saveBtnText.textContent = 'Menunggu OCR...';
                pollOcrResult(capturedFilename, 0);
                return;
            }

            pollOcrResult(capturedFilename, 0);
        }).catch(function (err) {
            if (err && err.name === 'AbortError') {
                console.log('[OCR] preview aborted for', capturedFilename);
                return;
            }
            clearOcrPolling();
            setOcrLoading(false);
            isOcrProcessing = false;
            // jangan reset activeOcrFilename jika abort — sudah di-retake
            if (err && err.message && err.message.indexOf('RATE_LIMITED') === 0) {
                var waitParts = err.message.split(':');
                var waitSecs = parseInt(waitParts[1], 10) || 60;
                renderOcrError('Terlalu cepat — FastAPI batasi 5 gambar/menit. Tunggu ' + waitSecs + ' detik lalu Retake.');
                showResultFeedback('Terlalu cepat. Tunggu ' + waitSecs + ' detik lalu Retake.', true);
                if (captureBtn) { captureBtn.disabled = true; setTimeout(function () { if (captureBtn) captureBtn.disabled = false; }, 3000); }
                activeOcrAbort = null;
                if (saveBtnText) saveBtnText.textContent = 'Simpan Reference';
                return;
            }
            activeOcrAbort = null;
            if (saveBtnText) saveBtnText.textContent = 'Simpan Reference';
            if (err && err.message === 'UNAUTHORIZED') {
                renderOcrError('Sesi berakhir. Silakan login kembali.');
                showResultFeedback('Sesi telah berakhir. Silakan login kembali.', true);
            } else {
                renderOcrError(err.message || 'Gagal memproses OCR');
                showResultFeedback('Gagal memproses OCR. Coba Retake.', true);
            }
        });
    }

    // ===== OCR Panel Helpers =====
    function initOcrPanel() {
        ocrPanel = document.getElementById('ocr-panel');
        ocrLoading = document.getElementById('ocr-loading');
        ocrLoadingSeconds = document.getElementById('ocr-loading-seconds');
        ocrCleanedWrapper = document.getElementById('ocr-cleaned-wrapper');
        ocrCleanedTextEl = document.getElementById('ocr-cleaned-text');
        ocrRawWrapper = document.getElementById('ocr-raw-wrapper');
        ocrRawTextEl = document.getElementById('ocr-raw-text');
        ocrMeta = document.getElementById('ocr-meta');
        ocrEngineEl = document.getElementById('ocr-engine');
        ocrTimeEl = document.getElementById('ocr-time');
        ocrProcessedAtEl = document.getElementById('ocr-processed-at');
        ocrLinesCountEl = document.getElementById('ocr-lines-count');
        ocrStatusBadge = document.getElementById('ocr-status-badge');
        ocrErrorEl = document.getElementById('ocr-error');
    }

    function showOcrPanel() {
        if (ocrPanel) ocrPanel.classList.remove('hidden');
    }

    function hideOcrPanel() {
        if (ocrPanel) ocrPanel.classList.add('hidden');
        clearOcrPolling();
        if (ocrLoading) ocrLoading.classList.add('hidden');
        if (ocrCleanedWrapper) ocrCleanedWrapper.classList.add('hidden');
        if (ocrRawWrapper) ocrRawWrapper.classList.add('hidden');
        if (ocrMeta) ocrMeta.classList.add('hidden');
        if (ocrErrorEl) { ocrErrorEl.classList.add('hidden'); ocrErrorEl.textContent = ''; }
        if (ocrStatusBadge) { ocrStatusBadge.textContent = 'idle'; ocrStatusBadge.className = 'px-2.5 py-0.5 rounded-full text-xs font-semibold border bg-[#E9ECEF] text-[#6C757D] border-[#6C757D]/30'; }
    }

    function setOcrLoading(isLoading) {
        if (!ocrPanel) return;
        showOcrPanel();
        if (isLoading) {
            if (ocrLoading) ocrLoading.classList.remove('hidden');
            if (ocrCleanedWrapper) ocrCleanedWrapper.classList.add('hidden');
            if (ocrRawWrapper) ocrRawWrapper.classList.add('hidden');
            if (ocrMeta) ocrMeta.classList.add('hidden');
            if (ocrErrorEl) ocrErrorEl.classList.add('hidden');
            if (ocrStatusBadge) { ocrStatusBadge.textContent = 'processing'; ocrStatusBadge.className = 'px-2.5 py-0.5 rounded-full text-xs font-semibold border bg-[#E9ECEF] text-[#6C757D] border-[#6C757D]/30'; }
            ocrStartTime = Date.now();
            clearInterval(ocrLoadingTimer);
            ocrLoadingTimer = setInterval(updateOcrLoadingTimer, 1000);
            updateOcrLoadingTimer();
        } else {
            if (ocrLoading) ocrLoading.classList.add('hidden');
            clearInterval(ocrLoadingTimer);
        }
    }

    function updateOcrLoadingTimer() {
        if (!ocrLoadingSeconds || !ocrStartTime) return;
        var elapsed = Math.floor((Date.now() - ocrStartTime) / 1000);
        ocrLoadingSeconds.textContent = elapsed + 's';
    }

    function clearOcrPolling() {
        if (ocrPollTimer) { clearTimeout(ocrPollTimer); ocrPollTimer = null; }
        if (ocrLoadingTimer) { clearInterval(ocrLoadingTimer); ocrLoadingTimer = null; }
    }

    function escapeHtml(str) {
        var div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    function renderOcrResult(data) {
        if (!data) return;
        // GUARD CP-016: hanya render jika data milik capture yang sedang aktif (anti stale)
        var dataFilename = data.original_filename || data.filename || '';
        if (activeOcrFilename && dataFilename && dataFilename !== activeOcrFilename) {
            console.warn('[OCR] stale result ignored', { expected: activeOcrFilename, got: dataFilename });
            return;
        }
        if (lastCapture && dataFilename && dataFilename !== lastCapture.filename) {
            console.warn('[OCR] stale vs lastCapture ignored', { lastCapture: lastCapture.filename, got: dataFilename });
            return;
        }
        var cleaned = data.cleaned_text || data.cleanedText || '';
        var raw = data.raw_text || data.rawText || '';
        var lines = data.lines || [];
        var engine = data.engine || '-';
        // Tuning RapidOCR (2026-09-12): tampilkan model rec (small=cepat, medium=akurat).
        var recModel = data.rec_model || data.recModel || '';
        var detModel = data.det_model || data.detModel || '';
        var engineLabel = recModel ? (engine + ' · ' + recModel) : engine;
        var procTime = data.processing_time_seconds || data.processing_time || '-';
        var processedAt = data.processed_at || data.processedAt || '-';
        var status = data.status || 'success';

        // Guard empty (Fix A): jangan render success kosong — tampilkan error retake
        var trimmedCleaned = (cleaned || '').toString().trim();
        var hasLines = lines && lines.length && lines.some(function (l) { return (l || '').toString().trim() !== ''; });
        if (status === 'success' && trimmedCleaned === '' && !hasLines) {
            console.warn('[OCR] empty cleaned_text — treating as failed', data);
            renderOcrError('OCR kosong — gambar terlalu gelap atau kontras rendah. Coba Retake dengan pencahayaan lebih terang dan jarak lebih dekat.');
            showResultFeedback('OCR kosong — coba Retake dengan pencahayaan lebih baik', true);
            isOcrProcessing = false;
            if (saveCaptureBtn) saveCaptureBtn.disabled = true;
            if (saveBtnText) saveBtnText.textContent = 'OCR Kosong — Retake Diperlukan';
            return;
        }

        console.log('[OCR] cleaned_text:', cleaned);
        console.log('[OCR] raw_text:', raw);
        console.log('[OCR RAW] file=' + dataFilename + ' engine=' + engine + ' rec_model=' + (recModel || '-') + ' lines=' + lines.length);
        // Kontrak RapidOCR (2026-09-11): 'none' = tidak ada teks = valid, bukan error/retake
        if (trimmedCleaned.toLowerCase() === 'none') {
            console.log('[OCR] tidak ada teks terdeteksi (none) — hasil valid, siap disimpan');
        }
        console.log('[OCR] full:', data);

        if (ocrStatusBadge) {
            ocrStatusBadge.textContent = status;
            if (status === 'success') {
                ocrStatusBadge.className = 'px-2.5 py-0.5 rounded-full text-xs font-semibold border bg-white text-[#212529] border-emerald-300';
            } else if (status === 'processing') {
                ocrStatusBadge.className = 'px-2.5 py-0.5 rounded-full text-xs font-semibold border bg-[#E9ECEF] text-[#6C757D] border-[#6C757D]/30';
            } else {
                ocrStatusBadge.className = 'px-2.5 py-0.5 rounded-full text-xs font-semibold border bg-[#E04438]/10 text-[#E04438] border-[#E04438]/30';
            }
        }

        if (ocrCleanedTextEl) ocrCleanedTextEl.textContent = cleaned || '-';
        if (ocrCleanedWrapper) ocrCleanedWrapper.classList.remove('hidden');

        if (raw && ocrRawTextEl) {
            ocrRawTextEl.textContent = raw;
            if (ocrRawWrapper) ocrRawWrapper.classList.remove('hidden');
        }

        if (ocrEngineEl) ocrEngineEl.textContent = engineLabel;
        if (ocrTimeEl) ocrTimeEl.textContent = procTime !== '-' ? procTime + 's' : '-';
        if (ocrProcessedAtEl) {
            try {
                var d = new Date(processedAt);
                ocrProcessedAtEl.textContent = isNaN(d.getTime()) ? processedAt : d.toLocaleString();
            } catch (e) { ocrProcessedAtEl.textContent = processedAt; }
        }
        if (ocrLinesCountEl) ocrLinesCountEl.textContent = lines.length;
        if (ocrMeta) ocrMeta.classList.remove('hidden');

        setOcrLoading(false);
        if (ocrErrorEl) ocrErrorEl.classList.add('hidden');
        try { if (typeof singleSetRotateBusy === 'function') singleSetRotateBusy(false); } catch (e) { }
    }

    function renderOcrError(message) {
        console.log('[OCR] error:', message);
        if (ocrErrorEl) { ocrErrorEl.textContent = message; ocrErrorEl.classList.remove('hidden'); }
        if (ocrStatusBadge) { ocrStatusBadge.textContent = 'failed'; ocrStatusBadge.className = 'px-2.5 py-0.5 rounded-full text-xs font-semibold border bg-[#E04438]/10 text-[#E04438] border-[#E04438]/30'; }
        setOcrLoading(false);
        try { if (typeof singleSetRotateBusy === 'function') singleSetRotateBusy(false); } catch (e) { }
    }

    function pollOcrResult(filename, attempt) {
        attempt = attempt || 0;
        // GUARD CP-016: jika filename bukan active, abort (stale poll)
        if (activeOcrFilename && filename !== activeOcrFilename) {
            console.warn('[OCR] poll stale aborted', filename, 'vs', activeOcrFilename);
            return;
        }
        if (attempt >= OCR_POLL_MAX_ATTEMPTS) {
            renderOcrError('Masih processing setelah 120 detik. Klik Cek Lagi (tanpa capture ulang) atau tunggu callback.');
            isOcrProcessing = false;
            if (saveBtnText) saveBtnText.textContent = 'Simpan Reference';
            // FIX timeout Label 1/2 (2026-10-06): masih-processing BUKAN gagal.
            // Jangan paksa disabled permanen; biarkan Cek Lagi tanpa capture ulang.
            showResultFeedback('Masih processing — klik Cek Lagi', false);
            // Deprecated Test UI fallback
            setTestBusy(false);
            resetTestButton();
            return;
        }

        var token = '';
        try { token = sessionStorage.getItem('label_inspection_token'); } catch (e) { }
        if (!token) return;

        // Jitter 0-500ms untuk hindari thundering herd + cache buster
        var jitter = Math.floor(Math.random() * 500);
        var delay = attempt === 0 ? 0 : OCR_POLL_INTERVAL_MS + jitter;
        try { if (ocrMeta) ocrMeta.textContent = 'OCR processing... ' + (attempt * 3) + 's / maks 120s'; } catch (e) { }

        ocrPollTimer = setTimeout(function () {
            // Guard lagi setelah delay — mungkin sudah retake
            if (activeOcrFilename && filename !== activeOcrFilename) {
                console.warn('[OCR] poll stale aborted (delayed)', filename, 'vs', activeOcrFilename);
                return;
            }
            fetch('/api/ocr/' + encodeURIComponent(filename) + '?_t=' + Date.now(), {
                headers: { 'Authorization': 'Bearer ' + token, 'Accept': 'application/json' }
            }).then(function (res) {
                if (res.status === 401) throw new Error('UNAUTHORIZED');
                // 429 dari Laravel (terusan rate-limit 1/menit FastAPI, fix 2026-09-15):
                // bawa retry_after_seconds agar pesan menunjukkan detik tunggu asli — tanpa polling sia-sia.
                if (res.status === 429) return res.json().then(function (d) {
                    var wait = (d && d.retry_after_seconds) || 60;
                    throw new Error('RATE_LIMITED:' + wait);
                }, function () { throw new Error('RATE_LIMITED'); });
                if (res.status === 422) throw new Error('EMPTY');
                if (res.status === 202) return { status: 'processing' };
                if (res.status === 404) return { status: 'not_found' };
                if (!res.ok) throw new Error('poll failed');
                return res.json();
            }).then(function (data) {
                var payload = data && data.data ? data.data : data;
                if (payload && payload.cleaned_text) {
                    var pf = payload.original_filename || payload.filename || '';
                    if (pf && pf !== filename) {
                        console.warn('[OCR] poll payload mismatch', pf, filename);
                        ocrPollTimer = setTimeout(function () { pollOcrResult(filename, attempt + 1); }, OCR_POLL_INTERVAL_MS + jitter);
                        return;
                    }
                    // GUARD lagi sebelum render
                    if (activeOcrFilename && pf && pf !== activeOcrFilename) {
                        console.warn('[OCR] poll stale payload vs active', pf, activeOcrFilename);
                        return;
                    }
                    pendingOcrData = payload;
                    renderOcrResult(payload);
                    isOcrProcessing = false;
                    activeOcrAbort = null;
                    if (saveCaptureBtn) saveCaptureBtn.disabled = false;
                    if (saveBtnText) saveBtnText.textContent = 'Simpan Reference';
                    showResultFeedback('OCR selesai \u2014 siap disimpan', false);
                    clearOcrPolling();
                    // Deprecated fallback
                    setTestBusy(false);
                    resetTestButton();
                    return;
                }
                if (payload && payload.status === 'empty') {
                    renderOcrError('OCR kosong — gambar terlalu gelap atau kontras rendah. Coba Retake dengan pencahayaan lebih terang.');
                    showResultFeedback('OCR kosong — coba Retake', true);
                    isOcrProcessing = false;
                    if (saveBtnText) saveBtnText.textContent = 'OCR Kosong — Retake Diperlukan';
                    if (saveCaptureBtn) saveCaptureBtn.disabled = true;
                    clearOcrPolling();
                    return;
                }
                if (payload && payload.status === 'processing') {
                    ocrPollTimer = setTimeout(function () { pollOcrResult(filename, attempt + 1); }, OCR_POLL_INTERVAL_MS + jitter);
                    return;
                }
                if (payload && payload.status === 'not_found') {
                    ocrPollTimer = setTimeout(function () { pollOcrResult(filename, attempt + 1); }, OCR_POLL_INTERVAL_MS + jitter);
                    return;
                }
                if (data && data.cleaned_text) {
                    var df = data.original_filename || data.filename || '';
                    if (df && df !== filename && df !== activeOcrFilename) {
                        console.warn('[OCR] payload mismatch (direct)', df, filename);
                        ocrPollTimer = setTimeout(function () { pollOcrResult(filename, attempt + 1); }, OCR_POLL_INTERVAL_MS + jitter);
                        return;
                    }
                    pendingOcrData = data;
                    renderOcrResult(data);
                    isOcrProcessing = false;
                    activeOcrAbort = null;
                    if (saveCaptureBtn) saveCaptureBtn.disabled = false;
                    if (saveBtnText) saveBtnText.textContent = 'Simpan Reference';
                    showResultFeedback('OCR selesai \u2014 siap disimpan', false);
                    clearOcrPolling();
                    setTestBusy(false);
                    resetTestButton();
                    return;
                }
                ocrPollTimer = setTimeout(function () { pollOcrResult(filename, attempt + 1); }, OCR_POLL_INTERVAL_MS + jitter);
            }).catch(function (err) {
                if (err && err.message === 'UNAUTHORIZED') {
                    try { sessionStorage.removeItem('label_inspection_token'); } catch (e) { }
                    renderOcrError('Sesi berakhir. Silakan login kembali.');
                    isOcrProcessing = false;
                    if (saveBtnText) saveBtnText.textContent = 'Simpan Reference';
                    setTestBusy(false);
                    resetTestButton();
                    return;
                }
                if (err && err.message === 'EMPTY') {
                    renderOcrError('OCR kosong — gambar terlalu gelap atau kontras rendah. Coba Retake dengan pencahayaan lebih terang.');
                    showResultFeedback('OCR kosong — coba Retake', true);
                    isOcrProcessing = false;
                    if (saveBtnText) saveBtnText.textContent = 'OCR Kosong — Retake Diperlukan';
                    if (saveCaptureBtn) saveCaptureBtn.disabled = true;
                    clearOcrPolling();
                    return;
                }
                if (err && err.message === 'RATE_LIMITED') {
                    // backoff exponential: 3s -> 5s -> 8s
                    var backoff = OCR_POLL_INTERVAL_MS * (attempt + 1) * 1.5;
                    var wait = Math.min(backoff, 8000) + jitter;
                    console.warn('[OCR] rate limited, backoff', wait);
                    ocrPollTimer = setTimeout(function () { pollOcrResult(filename, attempt + 1); }, wait);
                    return;
                }
                ocrPollTimer = setTimeout(function () { pollOcrResult(filename, attempt + 1); }, OCR_POLL_INTERVAL_MS + jitter);
            });
        }, delay);
    }

    function sendToTest() {
        if (!lastCapture || !lastCapture.blob) {
            showTestFeedback('No capture to test.', true);
            return;
        }

        var token = '';
        try { token = sessionStorage.getItem('label_inspection_token'); } catch (e) { }
        if (!token) {
            showTestFeedback('Sesi telah berakhir. Silakan login kembali.', true);
            return;
        }

        setTestBusy(true);
        showTestFeedback('Mengirim ke external service...', false);
        setOcrLoading(true);

        if (testBtnIcon) {
            testBtnIcon.innerHTML = '<circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>';
        }
        if (testBtnText) testBtnText.textContent = 'Sending...';

        var fd = new FormData();
        fd.append('image', lastCapture.blob, lastCapture.filename);
        fd.append('template_id', lastCapture.templateId);
        fd.append('template_name', lastCapture.templateName);
        fd.append('template_width', lastCapture.widthCm * 10);
        fd.append('template_height', lastCapture.heightCm * 10);
        fd.append('filename', lastCapture.filename);
        fd.append('resolution_w', lastCapture.widthPx);
        fd.append('resolution_h', lastCapture.heightPx);
        fd.append('filesize', lastCapture.filesize);

        var capturedFilename = lastCapture.filename;

        fetch('/api/test', {
            method: 'POST',
            headers: { 'Authorization': 'Bearer ' + token },
            body: fd
        }).then(function (res) {
            if (res.status === 401) {
                try { sessionStorage.removeItem('label_inspection_token'); } catch (e) { }
                throw new Error('UNAUTHORIZED');
            }
            if (!res.ok) return res.json().then(function (d) { throw new Error(d.message || 'Server error'); });
            return res.json();
        }).then(function (data) {
            console.log('[TestSignal] Response:', data);

            // Hybrid: cek apakah sync OCR langsung ada cleaned_text
            var syncOcr = null;
            if (data && data.data) {
                if (data.data.cleaned_text) syncOcr = data.data;
                else if (data.data.ocr && data.data.ocr.cleaned_text) syncOcr = data.data.ocr;
                else if (data.data.data && data.data.data.cleaned_text) syncOcr = data.data.data;
            }
            if (syncOcr && syncOcr.cleaned_text) {
                renderOcrResult(syncOcr);
                setTestBusy(false);
                resetTestButton();
                showTestFeedback('OCR selesai (sync)', false);
                return;
            }

            // Async: server return queued/processing — mulai polling PULL sebagai fallback untuk webhook
            showTestFeedback('Terkirim — menunggu OCR (webhook)...', false);
            // Tetap polling sebagai fallback, jika webhook sudah masuk DB akan langsung success
            pollOcrResult(capturedFilename, 0);
            // Jangan reset busy di sini — polling akan reset saat success/timeout
            // Tapi tetap update button text agar tidak stuck di Sending...
            if (testBtnText) testBtnText.textContent = 'Processing...';
        }).catch(function (err) {
            clearOcrPolling();
            setOcrLoading(false);
            setTestBusy(false);
            resetTestButton();
            if (err && err.message === 'UNAUTHORIZED') {
                showTestFeedback('Sesi telah berakhir. Silakan login kembali.', true);
                renderOcrError('Sesi berakhir. Silakan login kembali.');
            } else {
                showTestFeedback('Gagal mengirim. Coba lagi.', true);
                renderOcrError(err.message || 'Gagal mengirim ke external service');
            }
        });
    }

    function saveToServer() {
        if (!lastCapture || !lastCapture.blob) {
            showResultFeedback('No capture to save.', true);
            return;
        }
        // OCR MODE (2026-09-11): simpan image + hasil OCR (pendingOcrData dari
        // triggerAutoOcr). Jika OCR kosong/gagal, simpan tetap jalan tanpa teks.
        var token = '';
        try { token = sessionStorage.getItem('label_inspection_token'); } catch (e) { }
        if (!token) {
            showResultFeedback('Sesi telah berakhir. Silakan login kembali.', true);
            return;
        }

        setSaveBusy(true);
        showLoading('Menyimpan reference...');

        var fd = new FormData();
        fd.append('image', lastCapture.blob, lastCapture.filename);
        fd.append('template_id', lastCapture.templateId);
        fd.append('template_name', lastCapture.templateName);
        // Jalur single lama: ikut kirim nama popup bila pernah diisi (tanpa RTT tambahan).
        if (pendingRefName && String(pendingRefName).trim() !== '') {
            fd.append('name', String(pendingRefName).trim().slice(0, REFNAME_MAX_LEN));
        }
        fd.append('template_width', lastCapture.widthCm * 10);
        fd.append('template_height', lastCapture.heightCm * 10);
        fd.append('filename', lastCapture.filename);
        fd.append('resolution_w', lastCapture.widthPx);
        fd.append('resolution_h', lastCapture.heightPx);
        fd.append('filesize', lastCapture.filesize);

        if (pendingOcrData) {
            if (pendingOcrData.cleaned_text) fd.append('cleaned_text', pendingOcrData.cleaned_text);
            if (pendingOcrData.raw_text) fd.append('raw_text', pendingOcrData.raw_text);
            if (pendingOcrData.lines) fd.append('lines', JSON.stringify(pendingOcrData.lines));
            if (Array.isArray(pendingOcrData.bold_lines)) fd.append('bold_lines', JSON.stringify(pendingOcrData.bold_lines));
            if (pendingOcrData.engine) fd.append('engine', pendingOcrData.engine);
            if (pendingOcrData.language) fd.append('language', pendingOcrData.language);
            if (pendingOcrData.ocr_filename || pendingOcrData.filename) fd.append('ocr_filename', pendingOcrData.ocr_filename || pendingOcrData.filename);
            if (pendingOcrData.processing_time_seconds) fd.append('processing_time_seconds', String(pendingOcrData.processing_time_seconds));
            if (pendingOcrData.processed_at) fd.append('processed_at', String(pendingOcrData.processed_at));
        }

        fetch('/api/references', {
            method: 'POST',
            headers: { 'Authorization': 'Bearer ' + token },
            body: fd
        }).then(function (res) {
            if (res.status === 401) {
                try { sessionStorage.removeItem('label_inspection_token'); } catch (e) { }
                throw new Error('UNAUTHORIZED');
            }
            if (!res.ok) return res.json().then(function (d) { throw new Error(d.message || 'Server error'); });
            return res.json();
        }).then(function (res) {
            // Backend kini auto-activate 1 sesi dalam transaksi yang sama,
            // tapi frontend tetap panggil activate sebagai safety-net idempoten
            // agar Check (?ref=) dan Daftar (badge Aktif) selalu 1 sumber.
            var refId = res && res.data && res.data.id ? res.data.id : null;
            var sessKey = res && res.data && res.data.session_key ? res.data.session_key : null;
            if (!refId) throw new Error('Server error');
            try { sessionStorage.setItem('last_reference_id', String(refId)); } catch (e) { }
            try { sessionStorage.setItem('last_reference_ocr', JSON.stringify(res.data.ocr_result || pendingOcrData || {})); } catch (e) { }
            if (sessKey) { try { sessionStorage.setItem('last_reference_session', String(sessKey)); } catch (e) { } }
            if (typeof showLoading === 'function') { try { showLoading('Mengaktifkan acuan...'); } catch (e) { } }
            return activateReferences([refId], token).then(function () { return res; }, function (actErr) {
                // Server sudah auto-activate — aktivasi susulan gagal (mis. race) tetap lanjut,
                // tapi catat agar badge Daftar bisa direkonsiliasi via re-fetch.
                try { console.warn('[REF] activate safety-net gagal, lanjut (server sudah auto-activate)', actErr); } catch (e) { }
                return res;
            });
        }).then(function (res) {
            hideLoading();
            var refId = res && res.data && res.data.id ? res.data.id : null;
            var sessKey = res && res.data && res.data.session_key ? res.data.session_key : null;
            showSuccess();
            // Continue → data label capture + raw teks tersimpan sebagai Reference
            // Acuan, lalu direct ke /check?ref=id (klik Continue atau auto fallback).
            var target = refId ? ('/check?ref=' + encodeURIComponent(refId)) : '/check';
            try { window.__refGoCheck = target; } catch (e) { }
            if (backToScanBtn) {
                backToScanBtn.disabled = false;
                backToScanBtn.innerHTML = 'Continue ke Check Label' +
                    ' <svg class="w-4 h-4 inline" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">' +
                    '<path stroke-linecap="round" stroke-linejoin="round" d="M17 8l4 4m0 0l-4 4m4-4H3"/></svg>';
            }
            // Auto direct fallback dalam 2.5s bila user tidak klik Continue
            setTimeout(function () {
                window.location.href = target;
            }, 2500);
        }).catch(function (err) {
            hideLoading();
            setSaveBusy(false);
            if (err && err.message === 'UNAUTHORIZED') {
                showResultFeedback('Sesi telah berakhir. Silakan login kembali.', true);
            } else {
                showResultFeedback('Gagal menyimpan. Silakan coba lagi.', true);
            }
        });
    }

    function renderResultInfo(m) {
        if (!resultInfoTemplate) return;
        resultInfoTemplate.textContent = m.templateId + ' \u2014 ' + m.templateName;
        resultInfoSize.textContent = m.widthCm + ' \u00d7 ' + m.heightCm + ' cm';
        resultInfoTime.textContent = formatDateTime(m.capturedAt);
        resultInfoResolution.textContent = m.widthPx + ' \u00d7 ' + m.heightPx + ' px';
        resultInfoFilename.textContent = m.filename;
        resultInfoFilesize.textContent = formatBytes(m.filesize);
    }

    // Rotate 90 derajat kanan (clockwise) untuk preview + OCR Reference.
    // Crop guide horizontal (mis. TL 160x35) -> canvas vertical (35x160) bila diputar.
    // Murni Canvas 2D bawaan, tanpa lib baru. Return canvas baru atau null bila gagal.
    function rotateCanvas90CW(srcCanvas) {
        if (!srcCanvas || !srcCanvas.width || !srcCanvas.height) return null;
        try {
            var dst = document.createElement('canvas');
            dst.width = srcCanvas.height;
            dst.height = srcCanvas.width;
            var ctx = dst.getContext('2d');
            if (!ctx) return null;
            ctx.translate(dst.width / 2, dst.height / 2);
            ctx.rotate(Math.PI / 2);
            ctx.drawImage(srcCanvas, -srcCanvas.width / 2, -srcCanvas.height / 2);
            return dst;
        } catch (e) {
            return null;
        }
    }

    // Render base horizontal pada derajat 0/90/180/270 (manual rotate, WYSIWYG untuk OCR).
    // deg 0 = horizontal asli, 90 = kanan 1x (vertical), 180 = putar 2x, 270 = kiri 1x.
    function renderBaseAtDeg(baseCanvas, deg) {
        if (!baseCanvas) return null;
        var d = ((deg % 360) + 360) % 360;
        if (d === 0) return baseCanvas;
        try {
            if (d === 180) {
                var c180 = document.createElement('canvas');
                c180.width = baseCanvas.width;
                c180.height = baseCanvas.height;
                var x180 = c180.getContext('2d');
                if (!x180) return null;
                x180.translate(c180.width / 2, c180.height / 2);
                x180.rotate(Math.PI);
                x180.drawImage(baseCanvas, -baseCanvas.width / 2, -baseCanvas.height / 2);
                return c180;
            }
            var steps = (d === 90) ? 1 : 3;
            var cur = baseCanvas;
            var tmp = null;
            for (var i = 0; i < steps; i++) {
                tmp = rotateCanvas90CW(cur);
                if (!tmp) return null;
                cur = tmp;
            }
            return cur;
        } catch (e) {
            return null;
        }
    }

    function degLabel(deg) {
        var d = ((deg % 360) + 360) % 360;
        return d + '°';
    }

    function isVerticalDeg(deg) {
        var d = ((deg % 360) + 360) % 360;
        return d === 90 || d === 270;
    }

    function onCaptureClick() {
        if (!activeStream || !selectedTemplate || !videoEl.videoWidth || videoEl.readyState < 2) {
            showCaptureFeedback('Camera is not ready yet.', true);
            return;
        }
        if (captureBtn) {
            captureBtn.disabled = true;
            // Debounce 1s — cegah double click spam
            setTimeout(function () { if (captureBtn) captureBtn.disabled = false; }, 1000);
        }
        try {
            captureFromCamera();
        } catch (e) {
            if (captureBtn) captureBtn.disabled = false;
            showCaptureFeedback('Capture failed. Please try again.', true);
        }
    }

    function captureFromCamera() {
        var content = getContentRect();
        if (!content) {
            if (captureBtn) captureBtn.disabled = false;
            return;
        }
        var g = getGuideBox(content);
        if (!g) {
            if (captureBtn) captureBtn.disabled = false;
            return;
        }

        var scaleX = videoEl.videoWidth / content.w;
        var scaleY = videoEl.videoHeight / content.h;
        var sx = Math.round((g.x - content.x) * scaleX);
        var sy = Math.round((g.y - content.y) * scaleY);
        var sw = Math.round(g.w * scaleX);
        var sh = Math.round(g.h * scaleY);

        sx = Math.max(0, Math.min(sx, videoEl.videoWidth - 1));
        sy = Math.max(0, Math.min(sy, videoEl.videoHeight - 1));
        sw = Math.max(1, Math.min(sw, videoEl.videoWidth - sx));
        sh = Math.max(1, Math.min(sh, videoEl.videoHeight - sy));

        var capCanvas = document.createElement('canvas');
        capCanvas.width = sw;
        capCanvas.height = sh;
        capCanvas.getContext('2d').drawImage(videoEl, sx, sy, sw, sh, 0, 0, sw, sh);

        // Manual rotate: preview default horizontal (0 derajat), OCR eksplisit via Proses.
        singleBase = capCanvas;
        singleDeg = 0;
        singleBusy = false;
        capCanvas.toBlob(function (blob) {
            if (captureBtn) captureBtn.disabled = false;
            if (!blob) {
                singleBase = null;
                showCaptureFeedback('Capture failed. Please try again.', true);
                return;
            }

            discardLastCapture();

            var now = new Date();
            var capDims = guideEffectiveDims();
            lastCapture = {
                blob: blob,
                url: URL.createObjectURL(blob),
                filename: buildCaptureFilename(now),
                templateId: selectedTemplate.id,
                templateName: selectedTemplate.name,
                widthCm: capDims ? capDims.cmW : selectedTemplate.width / 10,
                heightCm: capDims ? capDims.cmH : selectedTemplate.height / 10,
                widthPx: sw,
                heightPx: sh,
                filesize: blob.size,
                capturedAt: now
            };
            pendingOcrData = null;
            isOcrProcessing = false;

            if (resultImage) resultImage.src = lastCapture.url;
            renderResultInfo(lastCapture);
            singleUpdateRotateUI();

            flashEffect();
            enterResultState();

            // Manual rotate: belum OCR. User atur rotasi lalu tekan Proses OCR.
            hideOcrPanel();
            showResultFeedback('Atur rotasi lalu tekan Proses OCR.', false);
            if (saveCaptureBtn) saveCaptureBtn.disabled = true;
            if (saveBtnText) saveBtnText.textContent = 'Simpan Reference';
            singleSetRotateBusy(false);
        }, 'image/png');
    }

    function singleUpdateRotateUI() {
        if (resultRotateDegEl) resultRotateDegEl.textContent = degLabel(singleDeg);
    }

    function singleSetRotateBusy(busy) {
        singleBusy = !!busy;
        if (resultRotateLeftEl) resultRotateLeftEl.disabled = busy || !lastCapture;
        if (resultRotateRightEl) resultRotateRightEl.disabled = busy || !lastCapture;
        if (resultProcessOcrEl) resultProcessOcrEl.disabled = busy || !lastCapture;
    }

    function singleRotate(dir) {
        if (singleBusy || isOcrProcessing) return;
        if (!singleBase || !lastCapture || !lastCapture.blob) {
            showResultFeedback('Capture dulu sebelum rotate.', true);
            return;
        }
        singleSetRotateBusy(true);
        var nextDeg = ((singleDeg + dir) % 360 + 360) % 360;
        var rendered = renderBaseAtDeg(singleBase, nextDeg);
        if (!rendered) {
            singleSetRotateBusy(false);
            showResultFeedback('Rotate gagal. Coba lagi.', true);
            return;
        }
        var rw = rendered.width;
        var rh = rendered.height;
        var vertical = isVerticalDeg(nextDeg);
        rendered.toBlob(function (blob) {
            if (!blob) {
                singleSetRotateBusy(false);
                showResultFeedback('Rotate gagal. Coba lagi.', true);
                return;
            }
            var oldUrl = lastCapture.url;
            var capDims = null;
            try { capDims = guideEffectiveDims(); } catch (e) { }
            var baseW = capDims ? capDims.cmW : selectedTemplate.width / 10;
            var baseH = capDims ? capDims.cmH : selectedTemplate.height / 10;
            lastCapture.blob = blob;
            lastCapture.url = URL.createObjectURL(blob);
            lastCapture.widthCm = vertical ? baseH : baseW;
            lastCapture.heightCm = vertical ? baseW : baseH;
            lastCapture.widthPx = rw;
            lastCapture.heightPx = rh;
            lastCapture.filesize = blob.size;
            try { if (oldUrl) URL.revokeObjectURL(oldUrl); } catch (e) { }
            singleDeg = nextDeg;
            if (resultImage) resultImage.src = lastCapture.url;
            renderResultInfo(lastCapture);
            singleUpdateRotateUI();
            // Rotate setelah OCR = basi, wajib Proses ulang.
            pendingOcrData = null;
            hideOcrPanel();
            if (saveCaptureBtn) saveCaptureBtn.disabled = true;
            showResultFeedback('Rotasi ' + degLabel(singleDeg) + ' — tekan Proses OCR.', false);
            singleSetRotateBusy(false);
        }, 'image/png');
    }

    function singleProcessOcr() {
        if (!lastCapture || !lastCapture.blob) {
            showResultFeedback('Capture dulu sebelum OCR.', true);
            return;
        }
        if (isOcrProcessing) return;
        singleSetRotateBusy(true);
        showResultFeedback('Mengirim ke OCR...', false);
        triggerAutoOcr();
    }

    // ===== Choose Label Reference — Jalur B (pilih dari daftar, tanpa scan ulang) =====

    function dualPad(n) { return (n < 10 ? '0' : '') + n; }

    function dualMakeBaseStamp(d) {
        d = d || new Date();
        return '' + d.getFullYear() + dualPad(d.getMonth() + 1) + dualPad(d.getDate()) +
            '-' + dualPad(d.getHours()) + dualPad(d.getMinutes()) + dualPad(d.getSeconds());
    }

    function dualEnsureSetKey() {
        if (!dualSetKey) dualSetKey = 'TSET-' + dualMakeBaseStamp(new Date());
        return dualSetKey;
    }
    function dualEnsureBaseStamp() {
        if (!dualBaseStamp) {
            var core = dualSetKey ? String(dualSetKey).replace(/^TSET-/, '') : dualMakeBaseStamp(new Date());
            dualBaseStamp = dualSheetCount > 1 ? (core + '-s' + dualCurrentSheet) : core;
        }
        return dualBaseStamp;
    }

    function dualBuildFilename(side) {
        var tpl = selectedTemplate ? selectedTemplate.id.toLowerCase() : 'x';
        return 'label-ref-' + tpl + '-' + dualEnsureBaseStamp() + '-' + side + '.png';
    }

    function dualBasisOf(filename) {
        if (!filename) return '';
        return String(filename).replace(/-(front|back)(-\d+)?(\.[a-z0-9]+)?$/i, '');
    }

    function dualGroupMineRows(rows) {
        var groups = {}, order = [];
        rows.forEach(function (r) {
            var fn = r.filename || '';
            var setKey = r.template_set_key ? String(r.template_set_key).trim() : '';
            var sheetNo = parseInt(r.sheet_no, 10) || 1;
            var sheetCount = parseInt(r.sheet_count, 10) || 1;
            var m = String(fn).match(/^(.*)-(front|back)(-\d+)?(?:-r\d+)?(\.[a-z0-9]+)?$/i);
            if (m || setKey) {
                var basis = setKey ? ('set:' + setKey) : m[1];
                var side = m ? m[2].toLowerCase() : (r.side || 'front');
                var idx = (m && m[3]) ? parseInt(m[3].slice(1), 10) : 1;
                if (idx !== 2) idx = 1;
                if (!groups[basis]) {
                    groups[basis] = {
                        basis: basis, templateSetKey: setKey || null, sheetCount: sheetCount,
                        allRows: [], front1: null, front2: null, back1: null, back2: null,
                        front: null, back: null, templateId: r.template_id
                    };
                    order.push(basis);
                }
                var grp = groups[basis];
                grp.sheetCount = Math.max(grp.sheetCount || 1, sheetCount, sheetNo);
                grp.allRows.push(r);
                // Thumbnail preview di kartu Choose diambil dari Lembar 1 (fallback baris pertama bila sheet 1 belum ada).
                if (sheetNo === 1 || (!grp.front1 && !grp.back1)) {
                    if (side === 'front') {
                        if (idx === 2 && !grp.front2) grp.front2 = r;
                        else if (idx === 1 && !grp.front1) grp.front1 = r;
                        else if (!grp.front1) grp.front1 = r;
                        else if (!grp.front2) grp.front2 = r;
                    }
                    if (side === 'back') {
                        if (idx === 2 && !grp.back2) grp.back2 = r;
                        else if (idx === 1 && !grp.back1) grp.back1 = r;
                        else if (!grp.back1) grp.back1 = r;
                        else if (!grp.back2) grp.back2 = r;
                    }
                }
                grp.front = grp.front1 || grp.front2 || grp.allRows[0] || null;
                grp.back = grp.back1 || grp.back2 || null;
            } else {
                var key = '__single__' + r.id;
                groups[key] = { basis: key, front: r, back: null, single: true, allRows: [r], sheetCount: 1 };
                order.push(key);
            }
        });
        return order.map(function (k) { return groups[k]; });
    }

    function dualCacheElements() {
        dualStep1El = document.getElementById('dual-step-1');
        dualStep2El = document.getElementById('dual-step-2');
        dualStepSaveEl = document.getElementById('dual-step-save');
        dualStageInfoEl = document.getElementById('dual-stage-info');
        dualSideBadgeEl = document.getElementById('dual-side-badge');
        dualFrontMiniEl = document.getElementById('dual-front-mini');
        dualFrontThumbEl = document.getElementById('dual-front-thumb');
        dualFrontMetaEl = document.getElementById('dual-front-meta');
        dualFrontOcrEl = document.getElementById('dual-front-ocr');
        dualRetakeFrontEl = document.getElementById('dual-retake-front');
        dualNextToBackEl = document.getElementById('dual-next-to-back');
        dualMiniFeedbackEl = document.getElementById('dual-mini-feedback');
        dualResultCardEl = document.getElementById('dual-result-card');
        dualFrontImgEl = document.getElementById('dual-result-front-img');
        dualBackImgEl = document.getElementById('dual-result-back-img');
        dualFrontTextEl = document.getElementById('dual-result-front-text');
        dualBackTextEl = document.getElementById('dual-result-back-text');
        dualFrontBadgeEl = document.getElementById('dual-front-badge');
        dualBackBadgeEl = document.getElementById('dual-back-badge');
        dualResultMetaEl = document.getElementById('dual-result-meta');
        dualSaveBtnEl = document.getElementById('dual-save-btn');
        dualSaveBtnTextEl = document.getElementById('dual-save-btn-text');
        dualSaveFeedbackEl = document.getElementById('dual-save-feedback');
        dualRetakeFront2El = document.getElementById('dual-retake-front-2');
        dualRetakeBack2El = document.getElementById('dual-retake-back-2');
        captureBtnTextEl = document.getElementById('capture-btn-text');
        successTitleEl = document.getElementById('success-title');
        successDescEl = document.getElementById('success-desc');
        dualBackLoadingEl = document.getElementById('dual-back-loading');
        dualBackThumbEl = document.getElementById('dual-back-thumb');
        dualBackLoadingFileEl = document.getElementById('dual-back-loading-file');
        dualBackLoadingSecsEl = document.getElementById('dual-back-loading-seconds');
        dualSheetStepperWrapEl = document.getElementById('dual-sheet-stepper-wrap');
        dualSheetStepperEl = document.getElementById('dual-sheet-stepper');
        dualSheetProgressLabelEl = document.getElementById('dual-sheet-progress-label');
        dualPrevSheetBtnEl = document.getElementById('dual-prev-sheet-btn');
        dualNextSheetBtnEl = document.getElementById('dual-next-sheet-btn');
        dualNextSheetTextEl = document.getElementById('dual-next-sheet-text');
        refDraftStatusPillEl = document.getElementById('ref-draft-status-pill');
        dualCacheRotateElements();
    }

    function dualCacheRotateElements() {
        dualRotateFrontLeftEl = document.getElementById('dual-rotate-front-left');
        dualRotateFrontRightEl = document.getElementById('dual-rotate-front-right');
        dualRotateFrontDegEl = document.getElementById('dual-rotate-front-deg');
        dualProcessFrontEl = document.getElementById('dual-process-front');
        dualBackMiniEl = document.getElementById('dual-back-mini');
        dualBackPreviewEl = document.getElementById('dual-back-preview');
        dualBackMetaEl = document.getElementById('dual-back-meta');
        dualBackOcrEl = document.getElementById('dual-back-ocr');
        dualRotateBackLeftEl = document.getElementById('dual-rotate-back-left');
        dualRotateBackRightEl = document.getElementById('dual-rotate-back-right');
        dualRotateBackDegEl = document.getElementById('dual-rotate-back-deg');
        dualProcessBackEl = document.getElementById('dual-process-back');
        dualRetakeBackEl = document.getElementById('dual-retake-back');
        dualBackFeedbackEl = document.getElementById('dual-back-feedback');
        dualNextToResultEl = document.getElementById('dual-next-to-result');
        dualRotateResFrontLeftEl = document.getElementById('dual-rotate-result-front-left');
        dualRotateResFrontRightEl = document.getElementById('dual-rotate-result-front-right');
        dualRotateResFrontDegEl = document.getElementById('dual-rotate-result-front-deg');
        dualReprocessFrontEl = document.getElementById('dual-reprocess-front');
        dualRotateResBackLeftEl = document.getElementById('dual-rotate-result-back-left');
        dualRotateResBackRightEl = document.getElementById('dual-rotate-result-back-right');
        dualRotateResBackDegEl = document.getElementById('dual-rotate-result-back-deg');
        dualReprocessBackEl = document.getElementById('dual-reprocess-back');
        dualProcessAllBtnEl = document.getElementById('dual-process-all-btn');
        dualProcessAllFeedbackEl = document.getElementById('dual-process-all-feedback');
        dualProcessAllTextEl = document.getElementById('dual-process-all-text');
        resultRotateLeftEl = document.getElementById('result-rotate-left');
        resultRotateRightEl = document.getElementById('result-rotate-right');
        resultRotateDegEl = document.getElementById('result-rotate-deg');
        resultProcessOcrEl = document.getElementById('result-process-ocr');
        dualCacheSplitElements();
    }

    var frontTabIdx = 1, backTabIdx = 1;

    function dualCacheSplitElements() {
        frontAdjustEl = document.getElementById('dual-front-adjust');
        backAdjustEl = document.getElementById('dual-back-adjust');
        frontSingleEl = document.getElementById('dual-front-single');
        backSingleEl = document.getElementById('dual-back-single');
        frontReviewImgEl = document.getElementById('dual-front-split-review');
        backReviewImgEl = document.getElementById('dual-back-split-review');
        frontTab1El = document.getElementById('dual-front-tab-1');
        frontTab2El = document.getElementById('dual-front-tab-2');
        frontOcrViewEl = document.getElementById('dual-front-ocr-view');
        // FIX-OCR-COLLAPSE (CP-074) — cache toggle/body collapsible, null-safe bila ID hilang.
        frontOcrToggleEl = document.getElementById('dual-front-ocr-toggle');
        frontOcrBodyEl = document.getElementById('dual-front-ocr-body');
        frontCheck1El = document.getElementById('dual-front-check-1');
        frontCheck2El = document.getElementById('dual-front-check-2');
        backTab1El = document.getElementById('dual-back-tab-1');
        backTab2El = document.getElementById('dual-back-tab-2');
        backOcrViewEl = document.getElementById('dual-back-ocr-view');
        // FIX-OCR-COLLAPSE (CP-074) — cache toggle/body collapsible, null-safe bila ID hilang.
        backOcrToggleEl = document.getElementById('dual-back-ocr-toggle');
        backOcrBodyEl = document.getElementById('dual-back-ocr-body');
        backCheck1El = document.getElementById('dual-back-check-1');
        backCheck2El = document.getElementById('dual-back-check-2');
        frontSplitWrapEl = document.getElementById('dual-front-split');
        frontSplitImg1El = document.getElementById('dual-front-split-img-1');
        frontSplitMeta1El = document.getElementById('dual-front-split-meta-1');
        frontSplitBadge1El = document.getElementById('dual-front-split-badge-1');
        frontSplitOcr1El = document.getElementById('dual-front-split-ocr-1');
        frontSplitImg2El = document.getElementById('dual-front-split-img-2');
        frontSplitMeta2El = document.getElementById('dual-front-split-meta-2');
        frontSplitBadge2El = document.getElementById('dual-front-split-badge-2');
        frontSplitOcr2El = document.getElementById('dual-front-split-ocr-2');
        backSplitWrapEl = document.getElementById('dual-back-split');
        backSplitImg1El = document.getElementById('dual-back-split-img-1');
        backSplitMeta1El = document.getElementById('dual-back-split-meta-1');
        backSplitBadge1El = document.getElementById('dual-back-split-badge-1');
        backSplitOcr1El = document.getElementById('dual-back-split-ocr-1');
        backSplitImg2El = document.getElementById('dual-back-split-img-2');
        backSplitMeta2El = document.getElementById('dual-back-split-meta-2');
        backSplitBadge2El = document.getElementById('dual-back-split-badge-2');
        backSplitOcr2El = document.getElementById('dual-back-split-ocr-2');
        resFrontImg1El = document.getElementById('dual-res-front-img-1');
        resFrontBadge1El = document.getElementById('dual-res-front-badge-1');
        resFrontText1El = document.getElementById('dual-res-front-text-1');
        resFrontImg2El = document.getElementById('dual-res-front-img-2');
        resFrontBadge2El = document.getElementById('dual-res-front-badge-2');
        resFrontText2El = document.getElementById('dual-res-front-text-2');
        resBackImg1El = document.getElementById('dual-res-back-img-1');
        resBackBadge1El = document.getElementById('dual-res-back-badge-1');
        resBackText1El = document.getElementById('dual-res-back-text-1');
        resBackImg2El = document.getElementById('dual-res-back-img-2');
        resBackBadge2El = document.getElementById('dual-res-back-badge-2');
        resBackText2El = document.getElementById('dual-res-back-text-2');
        [['front', 1], ['front', 2], ['back', 1], ['back', 2]].forEach(function (pair) {
            var b = document.getElementById('dual-mark-blank-' + pair[0] + '-' + pair[1]);
            if (b && !b.dataset.blankBound) {
                b.dataset.blankBound = '1';
                b.addEventListener('click', function () {
                    dualMarkSplitBlank(pair[0], pair[1]);
                });
            }
        });
    }

    // Belah sisi PANJANG canvas final tepat di tengah (tanpa hardcode sumbu).
    // Return { c1, c2, horizontal } atau null bila gagal. Overlap 0 px.
    function splitLongSide(finalCanvas) {
        if (!finalCanvas || !finalCanvas.width || !finalCanvas.height) return null;
        try {
            var w = finalCanvas.width, h = finalCanvas.height;
            var horizontal = w >= h;
            var c1 = document.createElement('canvas');
            var c2 = document.createElement('canvas');
            if (horizontal) {
                var w1 = Math.floor(w / 2);
                c1.width = w1; c1.height = h;
                c2.width = w - w1; c2.height = h;
                c1.getContext('2d').drawImage(finalCanvas, 0, 0, w1, h, 0, 0, w1, h);
                c2.getContext('2d').drawImage(finalCanvas, w1, 0, w - w1, h, 0, 0, w - w1, h);
            } else {
                var h1 = Math.floor(h / 2);
                c1.width = w; c1.height = h1;
                c2.width = w; c2.height = h - h1;
                c1.getContext('2d').drawImage(finalCanvas, 0, 0, w, h1, 0, 0, w, h1);
                c2.getContext('2d').drawImage(finalCanvas, 0, h1, w, h - h1, 0, 0, w, h - h1);
            }
            return { c1: c1, c2: c2, horizontal: horizontal };
        } catch (e) {
            return null;
        }
    }

    function dualBuildSplitFilename(side, idx) {
        var tpl = selectedTemplate ? selectedTemplate.id.toLowerCase() : 'x';
        var rev = (dualSplitRev && dualSplitRev[side] > 0) ? ('-r' + dualSplitRev[side]) : '';
        return 'label-ref-' + tpl + '-' + dualEnsureBaseStamp() + '-' + side + '-' + idx + rev + '.png';
    }

    function dualFireSideDoneCallback(side) {
        var cb = dualSideDoneCallbacks && dualSideDoneCallbacks[side];
        if (dualSideDoneCallbacks) dualSideDoneCallbacks[side] = null;
        if (typeof cb === 'function') {
            try { cb(); } catch (e) { }
        }
    }

    function dualCleanupSplitFiles(side) {
        var token = '';
        try { token = sessionStorage.getItem('label_inspection_token') || ''; } catch (e) { }
        if (!token) return;
        [1, 2].forEach(function (idx) {
            var sc = splitGetCap(side, idx);
            if (sc && sc.filename) {
                fetch('/api/ocr/retake-cleanup', {
                    method: 'POST',
                    headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ filename: sc.filename })
                }).then(function (r) { return r.json(); })
                    .catch(function (e) { });
            }
        });
    }

    function splitGetCap(side, idx) {
        if (side === 'front') return idx === 1 ? splitFrontA : splitFrontB;
        return idx === 1 ? splitBackA : splitBackB;
    }

    function splitSetCap(side, idx, cap) {
        if (side === 'front') { if (idx === 1) splitFrontA = cap; else splitFrontB = cap; }
        else { if (idx === 1) splitBackA = cap; else splitBackB = cap; }
    }

    function splitGetOcr(side, idx) {
        if (side === 'front') return idx === 1 ? ocrFront1 : ocrFront2;
        return idx === 1 ? ocrBack1 : ocrBack2;
    }

    function splitSetOcr(side, idx, ocr) {
        if (side === 'front') { if (idx === 1) ocrFront1 = ocr; else ocrFront2 = ocr; }
        else { if (idx === 1) ocrBack1 = ocr; else ocrBack2 = ocr; }
    }

    function splitGetDone(side, idx) {
        if (side === 'front') return idx === 1 ? doneFront1 : doneFront2;
        return idx === 1 ? doneBack1 : doneBack2;
    }

    function splitSetDone(side, idx, done) {
        if (side === 'front') { if (idx === 1) doneFront1 = !!done; else doneFront2 = !!done; }
        else { if (idx === 1) doneBack1 = !!done; else doneBack2 = !!done; }
        dualSyncSplitAggregates();
    }

    function dualSyncSplitAggregates() {
        dualFrontDone = doneFront1 && doneFront2;
        dualBackDone = doneBack1 && doneBack2;
    }

    function splitGetAbort(side, idx) {
        if (side === 'front') return idx === 1 ? splitAbortFront1 : splitAbortFront2;
        return idx === 1 ? splitAbortBack1 : splitAbortBack2;
    }

    function splitSetAbort(side, idx, ac) {
        if (side === 'front') { if (idx === 1) splitAbortFront1 = ac; else splitAbortFront2 = ac; }
        else { if (idx === 1) splitAbortBack1 = ac; else splitAbortBack2 = ac; }
    }

    function splitAbortAll(side) {
        [1, 2].forEach(function (idx) {
            var ac = splitGetAbort(side, idx);
            if (ac) { try { ac.abort(); } catch (e) { } }
            splitSetAbort(side, idx, null);
        });
    }

    function splitPanelEls(side, idx) {
        var mini = (side === 'front')
            ? (idx === 1
                ? { img: frontSplitImg1El, meta: frontSplitMeta1El, badge: frontSplitBadge1El, ocr: frontSplitOcr1El }
                : { img: frontSplitImg2El, meta: frontSplitMeta2El, badge: frontSplitBadge2El, ocr: frontSplitOcr2El })
            : (idx === 1
                ? { img: backSplitImg1El, meta: backSplitMeta1El, badge: backSplitBadge1El, ocr: backSplitOcr1El }
                : { img: backSplitImg2El, meta: backSplitMeta2El, badge: backSplitBadge2El, ocr: backSplitOcr2El });
        var res = (side === 'front')
            ? (idx === 1
                ? { img: resFrontImg1El, badge: resFrontBadge1El, text: resFrontText1El }
                : { img: resFrontImg2El, badge: resFrontBadge2El, text: resFrontText2El })
            : (idx === 1
                ? { img: resBackImg1El, badge: resBackBadge1El, text: resBackText1El }
                : { img: resBackImg2El, badge: resBackBadge2El, text: resBackText2El });
        return { mini: mini, res: res };
    }

    function splitRevokeSide(side) {
        [1, 2].forEach(function (idx) {
            var cap = splitGetCap(side, idx);
            if (cap && cap.url) { try { URL.revokeObjectURL(cap.url); } catch (e) { } }
            splitSetCap(side, idx, null);
            splitSetOcr(side, idx, null);
            splitSetDone(side, idx, false);
        });
    }

    function splitSetAdjustVisible(side, visible) {
        var el = side === 'front' ? frontAdjustEl : backAdjustEl;
        if (!el) return;
        if (visible) el.classList.remove('hidden');
        else el.classList.add('hidden');
    }

    function splitResetPanels(side) {
        splitSetAdjustVisible(side, true);
        splitSetTripleVisible(side, false);
        if (side === 'front') { frontTabIdx = 1; } else { backTabIdx = 1; }
        // FIX-OCR-COLLAPSE (CP-074) — retake/reset kembali tertutup default.
        try { dualOcrToggleSet(side, false); } catch (e) { }
        setSplitTab(side, 1);
        splitSetCheck(side, 1, false);
        splitSetCheck(side, 2, false);
        refreshSplitView(side);
        [1, 2].forEach(function (idx) {
            var els = splitPanelEls(side, idx);
            if (els.mini.img) els.mini.img.removeAttribute('src');
            if (els.mini.meta) els.mini.meta.textContent = '-';
            if (els.mini.ocr) els.mini.ocr.textContent = 'Menunggu split...';
            if (els.res.img) els.res.img.removeAttribute('src');
            if (els.res.text) {
                els.res.text.textContent = '-';
                renderSplitIconStrip(els.res.text, null);
            }
            dualSetSplitBadge(els.mini.badge, 'idle', 'Label ' + idx + ' · idle');
            dualSetSplitBadge(els.res.badge, 'idle', 'Label ' + idx + ' · idle');
        });
        var wrap = side === 'front' ? frontSplitWrapEl : backSplitWrapEl;
        if (wrap) wrap.classList.add('hidden');
    }

    function dualSetSplitBadge(el, state, label) {
        if (!el) return;
        el.textContent = label || state;
        var base = 'px-2.5 py-0.5 rounded-full text-xs font-semibold border ';
        if (state === 'success') el.className = base + 'bg-white text-[#212529] border-emerald-300';
        else if (state === 'failed') el.className = base + 'bg-[#E04438]/10 text-[#E04438] border-[#E04438]/30';
        else if (state === 'processing') el.className = base + 'bg-[#E9ECEF] text-[#6C757D] border-[#6C757D]/30';
        else el.className = base + 'bg-[#E9ECEF] text-[#6C757D] border-[#6C757D]/30';
    }

    function splitUpdateMeta(sides) {
        sides = sides || ['front', 'back'];
        sides.forEach(function (side) {
            [1, 2].forEach(function (idx) {
                var cap = splitGetCap(side, idx);
                var els = splitPanelEls(side, idx);
                if (cap && els.mini.meta && selectedTemplate) {
                    els.mini.meta.textContent = selectedTemplate.id + ' - ' + selectedTemplate.name + ' - ' +
                        cap.widthCm + ' x ' + cap.heightCm + ' cm - ' + cap.filename;
                }
                if (cap && els.mini.img && !els.mini.img.getAttribute('src')) els.mini.img.src = cap.url;
            });
        });
    }

    // Box OCR tunggal bertab: 1 box menampilkan teks Label 1 / Label 2 sesuai tombol.
    function splitTabEls(side) {
        if (side === 'front') return { t1: frontTab1El, t2: frontTab2El, view: frontOcrViewEl };
        return { t1: backTab1El, t2: backTab2El, view: backOcrViewEl };
    }

    function splitActiveTab(side) { return side === 'front' ? frontTabIdx : backTabIdx; }

    function setSplitTab(side, idx) {
        if (side === 'front') frontTabIdx = idx === 2 ? 2 : 1;
        else backTabIdx = idx === 2 ? 2 : 1;
        var els = splitTabEls(side);
        var on = 'px-3.5 py-1.5 rounded-full text-xs font-semibold border bg-[#0284C7] text-white border-[#0284C7] transition focus:outline-none focus:ring-2 focus:ring-[#0284C7] disabled:opacity-50 disabled:cursor-not-allowed';
        var off = 'px-3.5 py-1.5 rounded-full text-xs font-semibold border border-[#6C757D]/40 text-[#212529] transition hover:bg-[#E9ECEF] focus:outline-none focus:ring-2 focus:ring-[#0284C7] disabled:opacity-50 disabled:cursor-not-allowed';
        var active = splitActiveTab(side);
        if (els.t1) els.t1.className = active === 1 ? on : off;
        if (els.t2) els.t2.className = active === 2 ? on : off;
        refreshSplitView(side);
    }

    function renderSplitOcrWithBold(el, displayTxt, boldLines) {
        if (!el) return;
        if (!Array.isArray(boldLines) || boldLines.length === 0) {
            el.textContent = displayTxt;
            return;
        }
        while (el.firstChild) el.removeChild(el.firstChild);
        for (var i = 0; i < boldLines.length; i++) {
            var row = boldLines[i] || {};
            var lineText = String(row.text || '');
            if (row.is_bold) {
                var st = document.createElement('strong');
                st.className = 'font-bold';
                st.textContent = lineText;
                el.appendChild(st);
            } else if (row.bold_prefix && lineText.indexOf(row.bold_prefix) === 0) {
                var sp = document.createElement('strong');
                sp.className = 'font-bold';
                sp.textContent = row.bold_prefix;
                el.appendChild(sp);
                el.appendChild(document.createTextNode(lineText.slice(row.bold_prefix.length)));
            } else {
                el.appendChild(document.createTextNode(lineText));
            }
            if (i < boldLines.length - 1) {
                el.appendChild(document.createTextNode('\n'));
            }
        }
    }

    function renderSplitIconStrip(preEl, iconSummary) {
        if (!preEl || !preEl.parentNode) return;
        var parent = preEl.parentNode;
        var existing = parent.querySelector('[data-icon-strip="1"]');
        var count = (iconSummary && Number(iconSummary.icon_count || 0)) || 0;
        var formatted = (iconSummary && typeof iconSummary.formatted_text === 'string' && iconSummary.formatted_text !== '[]')
            ? iconSummary.formatted_text
            : '';
        if (count <= 0 || !formatted) {
            if (existing) existing.classList.add('hidden');
            return;
        }
        if (!existing) {
            existing = document.createElement('div');
            existing.setAttribute('data-icon-strip', '1');
            existing.className = 'mt-1.5 px-2.5 py-2 rounded-lg bg-sky-50 border border-sky-200 text-xs text-[#212529] flex flex-col gap-1';
            parent.insertBefore(existing, preEl.nextSibling);
        }
        while (existing.firstChild) existing.removeChild(existing.firstChild);
        existing.classList.remove('hidden');

        var hdr = document.createElement('div');
        hdr.className = 'flex items-center gap-1.5 font-semibold text-sky-900';
        var badge = document.createElement('span');
        badge.className = 'px-1.5 py-0.5 rounded bg-sky-600 text-white text-[10px] font-bold';
        badge.textContent = 'SIMBOL (' + count + ')';
        var lbl = document.createElement('span');
        lbl.textContent = 'Simbol perawatan terdeteksi:';
        hdr.appendChild(badge);
        hdr.appendChild(lbl);

        var body = document.createElement('div');
        body.className = 'font-mono text-[11px] text-[#212529] break-words';
        body.textContent = formatted;

        existing.appendChild(hdr);
        existing.appendChild(body);
    }

    function refreshSplitView(side) {
        var els = splitTabEls(side);
        if (!els.view) return;
        var idx = splitActiveTab(side);
        var store = splitPanelEls(side, idx).mini.ocr;
        var txt = store && store.textContent ? store.textContent : '';
        var ocr = splitGetOcr(side, idx);
        var boldLines = (ocr && Array.isArray(ocr.bold_lines) && !isSplitBlankText(ocr.cleaned_text || ocr.cleanedText)) ? ocr.bold_lines : null;
        var iconSummary = (ocr && !isSplitBlankText(ocr.cleaned_text || ocr.cleanedText)) ? (ocr.icon_summary || null) : null;
        if (!txt || txt === 'Menunggu split...') {
            els.view.textContent = 'Pilih Label 1 / Label 2 untuk melihat hasil ekstraksi.';
            renderSplitIconStrip(els.view, null);
        } else {
            renderSplitOcrWithBold(els.view, txt, boldLines);
            renderSplitIconStrip(els.view, iconSummary);
        }
    }

    // FIX-OCR-COLLAPSE (CP-074) — collapsible Hasil ekstraksi teks, default tertutup.
    // Tab render di atas SENGAJA tidak memaksa show body (P3 planning).
    function dualOcrToggleEls(side) {
        if (side === 'front') return { toggle: frontOcrToggleEl, body: frontOcrBodyEl };
        return { toggle: backOcrToggleEl, body: backOcrBodyEl };
    }
    function dualOcrToggleSet(side, open) {
        var els = dualOcrToggleEls(side);
        if (!els.toggle || !els.body) return;
        if (open) els.body.classList.remove('hidden');
        else els.body.classList.add('hidden');
        try { els.toggle.setAttribute('aria-expanded', open ? 'true' : 'false'); } catch (e) { }
        var label = null;
        try { label = els.toggle.querySelector('[data-ocr-toggle-label]'); } catch (e) { label = null; }
        if (label) label.textContent = open ? 'Sembunyikan' : 'Lihat teks';
        var chev = null;
        try { chev = els.toggle.querySelector('svg'); } catch (e) { chev = null; }
        if (chev) { if (open) chev.classList.add('rotate-180'); else chev.classList.remove('rotate-180'); }
    }
    function dualOcrToggleWireOne(side) {
        var els = dualOcrToggleEls(side);
        if (!els.toggle || !els.body) return;
        if (els.toggle.dataset && els.toggle.dataset.wired) return;
        if (els.toggle.dataset) els.toggle.dataset.wired = '1';
        els.toggle.addEventListener('click', function (e) {
            if (e) { try { e.preventDefault(); } catch (err) { } }
            var isHidden = els.body.classList.contains('hidden');
            dualOcrToggleSet(side, isHidden);
        });
    }
    function dualOcrToggleWire() {
        dualOcrToggleWireOne('front');
        dualOcrToggleWireOne('back');
    }

    function splitCheckEl(side, idx) {
        if (side === 'front') return idx === 1 ? frontCheck1El : frontCheck2El;
        return idx === 1 ? backCheck1El : backCheck2El;
    }

    function splitSetCheck(side, idx, show) {
        var el = splitCheckEl(side, idx);
        if (!el) return;
        if (show) el.classList.remove('hidden');
        else el.classList.add('hidden');
    }

    // Toggle blok single (review + adjust) vs triple (review + Label 1 + Label 2 + box tab).
    function splitSetTripleVisible(side, triple) {
        var single = side === 'front' ? frontSingleEl : backSingleEl;
        var wrap = side === 'front' ? frontSplitWrapEl : backSplitWrapEl;
        if (single) { if (triple) single.classList.add('hidden'); else single.classList.remove('hidden'); }
        if (wrap) { if (triple) wrap.classList.remove('hidden'); else wrap.classList.add('hidden'); }
    }

    function dualGetBase(side) { return side === 'front' ? dualBaseFront : dualBaseBack; }
    function dualGetDeg(side) { return side === 'front' ? dualDegFront : dualDegBack; }
    function dualSetDeg(side, deg) {
        var d = ((deg % 360) + 360) % 360;
        if (side === 'front') dualDegFront = d; else dualDegBack = d;
        dualUpdateDegLabels();
    }
    function dualGetBusy(side) { return side === 'front' ? dualBusyFront : dualBusyBack; }
    function dualSetBusy(side, busy) {
        if (side === 'front') dualBusyFront = !!busy; else dualBusyBack = !!busy;
        if (typeof dualUpdateProcessAllState === 'function') dualUpdateProcessAllState();
    }

    function dualUpdateDegLabels() {
        if (dualRotateFrontDegEl) dualRotateFrontDegEl.textContent = degLabel(dualDegFront);
        if (dualRotateBackDegEl) dualRotateBackDegEl.textContent = degLabel(dualDegBack);
        if (dualRotateResFrontDegEl) dualRotateResFrontDegEl.textContent = degLabel(dualDegFront);
        if (dualRotateResBackDegEl) dualRotateResBackDegEl.textContent = degLabel(dualDegBack);
    }

    function dualSetRotateUI(side, enabled) {
        var dis = !enabled;
        if (side === 'front') {
            if (dualRotateFrontLeftEl) dualRotateFrontLeftEl.disabled = dis;
            if (dualRotateFrontRightEl) dualRotateFrontRightEl.disabled = dis;
            if (dualRotateResFrontLeftEl) dualRotateResFrontLeftEl.disabled = dis;
            if (dualRotateResFrontRightEl) dualRotateResFrontRightEl.disabled = dis;
        } else {
            if (dualRotateBackLeftEl) dualRotateBackLeftEl.disabled = dis;
            if (dualRotateBackRightEl) dualRotateBackRightEl.disabled = dis;
            if (dualRotateResBackLeftEl) dualRotateResBackLeftEl.disabled = dis;
            if (dualRotateResBackRightEl) dualRotateResBackRightEl.disabled = dis;
        }
    }

    function dualSetProcessUI(side, enabled) {
        var dis = !enabled;
        if (side === 'front') {
            if (dualProcessFrontEl) dualProcessFrontEl.disabled = dis;
            if (dualReprocessFrontEl) dualReprocessFrontEl.disabled = dis;
        } else {
            if (dualProcessBackEl) dualProcessBackEl.disabled = dis;
            if (dualReprocessBackEl) dualReprocessBackEl.disabled = dis;
        }
    }

    function dualShowBackMiniFeedback(msg, isError) {
        if (!dualBackFeedbackEl) return;
        dualBackFeedbackEl.textContent = msg || '';
        dualBackFeedbackEl.className = 'text-xs font-medium ' + (isError ? 'text-[#E04438]' : 'text-[#6C757D]');
    }

    function dualShowBackMini(cap) {
        try { dualHideBackLoading(); } catch (e) { }
        if (dualResultCardEl) dualResultCardEl.classList.add('hidden');
        if (dualFrontMiniEl) dualFrontMiniEl.classList.add('hidden');
        if (dualBackMiniEl) dualBackMiniEl.classList.remove('hidden');
        if (cap) {
            if (dualBackPreviewEl) dualBackPreviewEl.src = cap.url;
            dualUpdateBackMini();
        }
        if (dualBackMiniEl && dualBackMiniEl.scrollIntoView) {
            try { dualBackMiniEl.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (e) { }
        }
    }

    function dualHideBackMini() {
        if (dualBackMiniEl) dualBackMiniEl.classList.add('hidden');
    }

    function dualUpdateBackMini() {
        if (!dualBackMiniEl || !lastCaptureBack) return;
        if (dualBackPreviewEl) dualBackPreviewEl.src = lastCaptureBack.url;
        if (backReviewImgEl && lastCaptureBack.url) {
            backReviewImgEl.src = lastCaptureBack.annotatedUrl || lastCaptureBack.url;
        }
        if (dualBackMetaEl && selectedTemplate) {
            var sizeTxt = lastCaptureBack.widthCm + ' x ' + lastCaptureBack.heightCm + ' cm';
            dualBackMetaEl.textContent = selectedTemplate.id + ' - ' + selectedTemplate.name + ' - ' + sizeTxt + ' - ' + lastCaptureBack.filename;
        }
        dualUpdateDegLabels();
    }

    function dualSyncResultImages() {
        if (dualFrontImgEl && lastCaptureFront) dualFrontImgEl.src = lastCaptureFront.annotatedUrl || lastCaptureFront.url;
        if (dualBackImgEl && lastCaptureBack) dualBackImgEl.src = lastCaptureBack.annotatedUrl || lastCaptureBack.url;
        ['front', 'back'].forEach(function (side) {
            [1, 2].forEach(function (idx) {
                var cap = splitGetCap(side, idx);
                var els = splitPanelEls(side, idx);
                if (cap && els.res.img) els.res.img.src = cap.url;
            });
        });
        dualUpdateDegLabels();
    }

    function dualInvalidateSide(side) {
        // Rotate ulang = split + OCR basi. Bersihkan belahan, kembali ke preview tunggal.
        splitAbortAll(side);
        splitRevokeSide(side);
        splitResetPanels(side);
        dualSyncSplitAggregates();
        if (side === 'front') {
            if (lastCaptureFront) lastCaptureFront.annotatedUrl = null;
            pendingOcrFront = null; dualFrontDone = false;
            dualSetBadge(dualFrontBadgeEl, 'idle', 'idle');
            if (dualFrontOcrEl) dualFrontOcrEl.textContent = 'Belum OCR — atur rotasi lalu tekan Proses.';
            if (dualFrontTextEl) dualFrontTextEl.textContent = 'Belum OCR — atur rotasi lalu tekan Proses.';
            dualShowMiniFeedback('Rotasi diubah — tekan Simpan.', false);
            dualSetStageInfo('front');
        } else {
            if (lastCaptureBack) lastCaptureBack.annotatedUrl = null;
            pendingOcrBack = null; dualBackDone = false;
            dualSetBadge(dualBackBadgeEl, 'idle', 'idle');
            if (dualBackOcrEl) dualBackOcrEl.textContent = 'Belum OCR — atur rotasi lalu tekan Proses.';
            if (dualBackTextEl) dualBackTextEl.textContent = 'Belum OCR — atur rotasi lalu tekan Proses.';
            dualShowBackMiniFeedback('Rotasi diubah — tekan Simpan.', false);
            dualShowSaveFeedback('Back diubah — proses ulang sebelum simpan.', true);
        }
        dualSetProcessUI(side, true);
        dualUpdateSaveState();
        if (typeof dualUpdateProcessAllState === 'function') dualUpdateProcessAllState();
    }

    function dualRotateSide(side, dir) {
        if (dualGetBusy(side)) return;
        var base = dualGetBase(side);
        var cap = side === 'front' ? lastCaptureFront : lastCaptureBack;
        if (!base || !cap) {
            if (side === 'front') dualShowMiniFeedback('Capture dulu sebelum rotate.', true);
            else dualShowBackMiniFeedback('Capture dulu sebelum rotate.', true);
            return;
        }
        dualSetBusy(side, true);
        dualSetRotateUI(side, false);
        var nextDeg = ((dualGetDeg(side) + dir) % 360 + 360) % 360;
        var rendered = renderBaseAtDeg(base, nextDeg);
        if (!rendered) {
            dualSetBusy(side, false);
            dualSetRotateUI(side, true);
            if (side === 'front') dualShowMiniFeedback('Rotate gagal. Coba lagi.', true);
            else dualShowBackMiniFeedback('Rotate gagal. Coba lagi.', true);
            return;
        }
        var rw = rendered.width;
        var rh = rendered.height;
        var vertical = isVerticalDeg(nextDeg);
        rendered.toBlob(function (blob) {
            dualSetBusy(side, false);
            if (!blob) {
                dualSetRotateUI(side, true);
                if (side === 'front') dualShowMiniFeedback('Rotate gagal. Coba lagi.', true);
                else dualShowBackMiniFeedback('Rotate gagal. Coba lagi.', true);
                return;
            }
            var oldUrl = cap.url;
            var capDims = null;
            try { capDims = guideEffectiveDims(); } catch (e) { }
            var baseW = capDims ? capDims.cmW : selectedTemplate.width / 10;
            var baseH = capDims ? capDims.cmH : selectedTemplate.height / 10;
            cap.blob = blob;
            cap.url = URL.createObjectURL(blob);
            cap.widthCm = vertical ? baseH : baseW;
            cap.heightCm = vertical ? baseW : baseH;
            cap.widthPx = rw;
            cap.heightPx = rh;
            cap.filesize = blob.size;
            try { if (oldUrl) URL.revokeObjectURL(oldUrl); } catch (e) { }
            dualSetDeg(side, nextDeg);
            if (side === 'front') {
                if (dualFrontThumbEl) dualFrontThumbEl.src = cap.url;
                dualUpdateFrontMini();
            } else {
                dualUpdateBackMini();
            }
            dualSyncResultImages();
            dualSetRotateUI(side, true);
            // Setiap rotate membuat OCR basi — wajib Proses ulang.
            dualInvalidateSide(side);
            refScheduleDraftSave();
            if (side === 'front') dualShowMiniFeedback('Rotasi ' + degLabel(nextDeg) + ' — tekan Simpan.', false);
            else dualShowBackMiniFeedback('Rotasi ' + degLabel(nextDeg) + ' — tekan Simpan.', false);
        }, 'image/png');
    }

    // Simpan sisi = kirim citra final (sesuai rotasi) ke detect-regions (OpenCV), lalu OCR sequential 1 lalu 2.
    function dualProcessSide(side, onSideDone) {
        var cap = side === 'front' ? lastCaptureFront : lastCaptureBack;
        var base = dualGetBase(side);
        if (!cap || !base) {
            if (side === 'front') dualShowMiniFeedback('Capture dulu sebelum proses.', true);
            else dualShowBackMiniFeedback('Capture dulu sebelum proses.', true);
            if (typeof onSideDone === 'function') { try { onSideDone(); } catch (e) { } }
            return;
        }
        if (dualGetBusy(side)) return;
        dualSideDoneCallbacks[side] = (typeof onSideDone === 'function') ? onSideDone : null;

        // Jika sisi ini diproses ulang (Reprocess), naikkan revisi filename & bersihkan cache/antrean lama
        if (splitGetCap(side, 1) || splitGetCap(side, 2) || splitGetDone(side, 1) || splitGetDone(side, 2)) {
            splitAbortAll(side);
            dualCleanupSplitFiles(side);
            dualSplitRev[side] = (dualSplitRev[side] || 0) + 1;
        }

        dualSetBusy(side, true);
        dualSetRotateUI(side, false);
        dualSetProcessUI(side, false);

        if (side === 'front') {
            dualShowMiniFeedback('Mendeteksi label & meluruskan otomatis (OpenCV)...', false);
            dualSetStageInfo('front-ocr');
            dualSetBadge(dualFrontBadgeEl, 'processing', 'mendeteksi...');
        } else {
            dualShowBackMiniFeedback('Mendeteksi label & meluruskan otomatis (OpenCV)...', false);
            dualSetStageInfo('back-ocr');
            dualSetBadge(dualBackBadgeEl, 'processing', 'mendeteksi...');
        }
        if (typeof dualUpdateProcessAllState === 'function') dualUpdateProcessAllState();

        var deg = dualGetDeg(side);
        var finalCanvas = renderBaseAtDeg(base, deg);
        if (!finalCanvas) {
            dualSetBusy(side, false);
            dualSetRotateUI(side, true);
            dualSetProcessUI(side, true);
            if (side === 'front') dualShowMiniFeedback('Proses gagal. Coba lagi.', true);
            else dualShowBackMiniFeedback('Proses gagal. Coba lagi.', true);
            dualFireSideDoneCallback(side);
            return;
        }

        finalCanvas.toBlob(function (blob) {
            if (!blob) {
                dualSetBusy(side, false);
                dualSetRotateUI(side, true);
                dualSetProcessUI(side, true);
                if (side === 'front') dualShowMiniFeedback('Gagal mengolah gambar.', true);
                else dualShowBackMiniFeedback('Gagal mengolah gambar.', true);
                dualFireSideDoneCallback(side);
                return;
            }

            var fd = new FormData();
            fd.append('image', blob, 'process-' + side + '.png');
            var token = '';
            try { token = sessionStorage.getItem('label_inspection_token') || localStorage.getItem('label_inspection_token') || ''; } catch (e) { }
            if (!token) {
                if (side === 'front') dualShowMiniFeedback('Sesi telah berakhir. Silakan login kembali.', true);
                else dualShowBackMiniFeedback('Sesi telah berakhir. Silakan login kembali.', true);
                dualSetBusy(side, false);
                dualSetRotateUI(side, true);
                dualSetProcessUI(side, true);
                dualFireSideDoneCallback(side);
                return;
            }
            var headers = {
                'Authorization': 'Bearer ' + token,
                'Accept': 'application/json'
            };

            fetch('/api/references/detect-regions', {
                method: 'POST',
                headers: headers,
                body: fd
            })
                .then(function (res) {
                    if (res.status === 401) {
                        try { sessionStorage.removeItem('label_inspection_token'); } catch (e) { }
                        throw new Error('UNAUTHORIZED');
                    }
                    var ct = res.headers.get('content-type') || '';
                    if (!res.ok) {
                        if (ct.indexOf('application/json') !== -1) {
                            return res.json().then(function (d) {
                                var firstErr = (d && d.errors && typeof d.errors === 'object') ? Object.values(d.errors)[0] : null;
                                var errDetail = Array.isArray(firstErr) ? firstErr[0] : firstErr;
                                throw new Error(errDetail || (d && d.message) || ('HTTP ' + res.status));
                            });
                        }
                        throw new Error('Server error (HTTP ' + res.status + ')');
                    }
                    if (ct.indexOf('application/json') === -1) {
                        throw new Error('Respon server bukan format JSON yang valid');
                    }
                    return res.json();
                })
                .then(function (data) {
                    if (!data || !data.success || !data.slots || data.slots.length < 2) {
                        var msg = (data && data.message) ? data.message : 'Gagal mendeteksi label.';
                        if (side === 'front') dualShowMiniFeedback(msg + ' Coba atur rotasi atau retake.', true);
                        else dualShowBackMiniFeedback(msg + ' Coba atur rotasi atau retake.', true);
                        dualSetBadge(side === 'front' ? dualFrontBadgeEl : dualBackBadgeEl, 'failed', 'gagal');
                        dualSetBusy(side, false);
                        dualSetRotateUI(side, true);
                        dualSetProcessUI(side, true);
                        if (typeof dualUpdateProcessAllState === 'function') dualUpdateProcessAllState();
                        dualFireSideDoneCallback(side);
                        return;
                    }
                    applyDetectedSlots(side, blob, data);
                })
                .catch(function (err) {
                    console.error('[AUTO-DETECT] Deteksi gagal:', err);
                    var errMsg = (err && err.message === 'UNAUTHORIZED')
                        ? 'Sesi berakhir. Silakan login kembali.'
                        : ((err && err.message) || 'Gagal deteksi otomatis. Periksa koneksi backend.');
                    if (side === 'front') dualShowMiniFeedback(errMsg, true);
                    else dualShowBackMiniFeedback(errMsg, true);
                    dualSetBusy(side, false);
                    dualSetRotateUI(side, true);
                    dualSetProcessUI(side, true);
                    dualFireSideDoneCallback(side);
                });
        }, 'image/png');
    }

    function dualPill(el, mode) {
        if (!el) return;
        var base = 'px-3 py-1.5 rounded-full border ';
        if (mode === 'active') el.className = base + 'bg-[#0284C7] text-white border-[#0284C7]';
        else if (mode === 'done') el.className = base + 'bg-[#F8F9FA] text-[#212529] border-emerald-300';
        else el.className = base + 'bg-[#E9ECEF] text-[#6C757D] border-[#6C757D]/30';
    }

    function dualSetStepper() {
        if (dualSide === 'front') {
            dualPill(dualStep1El, 'active');
            dualPill(dualStep2El, lastCaptureBack ? 'done' : 'idle');
            dualPill(dualStepSaveEl, 'idle');
        } else if (dualSide === 'back') {
            dualPill(dualStep1El, lastCaptureFront ? 'done' : 'idle');
            dualPill(dualStep2El, 'active');
            dualPill(dualStepSaveEl, 'idle');
        } else {
            dualPill(dualStep1El, 'done');
            dualPill(dualStep2El, 'done');
            dualPill(dualStepSaveEl, 'active');
        }
        if (dualStep1El) dualStep1El.textContent = lastCaptureFront ? '1 · Front (Depan) ✓' : '1 · Front (Depan)';
        if (dualStep2El) dualStep2El.textContent = lastCaptureBack ? '2 · Back (Belakang) ✓' : '2 · Back (Belakang)';
        if (dualStepSaveEl) {
            var allDone = doneFront1 && doneFront2 && doneBack1 && doneBack2;
            dualStepSaveEl.textContent = allDone ? '3 · Simpan Reference (Siap)' : '3 · Review & Simpan';
        }
    }

    function dualSetStageInfo(kind) {
        if (!dualStageInfoEl) return;
        var html = '';
        var sheetPrefix = dualSheetCount > 1 ? ('<span class="inline-block mr-1.5 px-2 py-0.5 rounded-md bg-[#0284C7]/15 text-[#0284C7] font-bold">Lembar ' + dualCurrentSheet + '/' + dualSheetCount + '</span> ') : '';
        if (kind === 'front-ocr') html = 'Memproses OCR <b>Sisi Depan</b>... tunggu hingga selesai.';
        else if (kind === 'front-ok') html = '<b>Sisi Depan tersimpan</b> &mdash; posisikan <b>SISI BELAKANG (Back)</b> di area kamera, lalu tekan <b>Capture Label 2</b>.';
        else if (kind === 'back') html = 'Tahap 2/3 &mdash; Posisikan <b>SISI BELAKANG (Back)</b> di area kamera, lalu tekan <b>Capture Label 2</b>.';
        else if (kind === 'back-ocr') html = 'Memproses OCR <b>Sisi Belakang</b>... tunggu hingga selesai.';
        else if (kind === 'back-ok') html = '<b>Sisi Belakang tersimpan</b> &mdash; periksa rotasi lalu tekan <b>Proses Semua</b>.';
        else if (kind === 'dual-review') html = 'Tahap 3/3 &mdash; <b>Review &amp; Rotasi:</b> Periksa orientasi kedua sisi. Putar bila miring, lalu tekan <b>Proses Semua</b>.';
        else if (kind === 'dual-ok') html = '<b>Semua 4 label siap</b> &mdash; periksa hasil ekstraksi di bawah, lalu tekan <b>Simpan 4 Label</b>.';
        else if (kind === 'saving') html = '<b>Menyimpan 4 label...</b> jangan tutup halaman.';
        else html = 'Tahap 1/3 &mdash; Posisikan <b>SISI DEPAN (Front)</b> di area kamera, lalu tekan <b>Capture Label</b>.';
        dualStageInfoEl.innerHTML = sheetPrefix + html;
    }

    function dualSetBadge(el, state, label) {
        if (!el) return;
        el.textContent = label || state;
        var base = 'px-2.5 py-0.5 rounded-full text-xs font-semibold border ';
        if (state === 'success') el.className = base + 'bg-white text-[#212529] border-emerald-300';
        else if (state === 'failed') el.className = base + 'bg-[#E04438]/10 text-[#E04438] border-[#E04438]/30';
        else if (state === 'processing') el.className = base + 'bg-sky-50 text-sky-700 border-sky-300 animate-pulse';
        else el.className = base + 'bg-[#E9ECEF] text-[#6C757D] border-[#6C757D]/30';
    }

    function dualApplyStageToCamera() {
        if (captureBtn) {
            if (dualSide === 'back') { captureBtn.setAttribute('data-side', 'back'); if (captureBtnTextEl) captureBtnTextEl.textContent = 'Capture Label 2'; }
            else { captureBtn.setAttribute('data-side', 'front'); if (captureBtnTextEl) captureBtnTextEl.textContent = 'Capture Label'; }
        }
        if (cameraLabelEl) {
            if (dualSide === 'back') cameraLabelEl.textContent = 'Kamera aktif - Sisi Belakang (Back)';
            else if (dualSide === 'done') cameraLabelEl.textContent = 'Kedua sisi selesai';
            else cameraLabelEl.textContent = 'Kamera aktif - Sisi Depan (Front)';
        }
        if (dualSideBadgeEl) {
            var sideLbl = (dualSide === 'back') ? 'BACK' : 'FRONT';
            dualSideBadgeEl.textContent = (dualSheetCount > 1)
                ? ('Lembar ' + dualCurrentSheet + '/' + dualSheetCount + ' · ' + sideLbl)
                : sideLbl;
        }
        dualSetStepper();
    }

    function dualRevokeSide(side) {
        var c = (side === 'front') ? lastCaptureFront : lastCaptureBack;
        if (c && c.url) { try { URL.revokeObjectURL(c.url); } catch (e) { } }
        if (side === 'front') lastCaptureFront = null; else lastCaptureBack = null;
    }

    function dualEmptySheetSnapshot() {
        return {
            dualSide: 'front',
            dualBaseStamp: null,
            lastCaptureFront: null,
            lastCaptureBack: null,
            dualBaseFront: null,
            dualBaseBack: null,
            dualDegFront: 0,
            dualDegBack: 0,
            dualBusyFront: false,
            dualBusyBack: false,
            splitFrontA: null,
            splitFrontB: null,
            splitBackA: null,
            splitBackB: null,
            ocrFront1: null,
            ocrFront2: null,
            ocrBack1: null,
            ocrBack2: null,
            doneFront1: false,
            doneFront2: false,
            doneBack1: false,
            doneBack2: false,
            refFront1: null,
            refFront2: null,
            refBack1: null,
            refBack2: null,
            pendingOcrFront: null,
            pendingOcrBack: null,
            dualFrontDone: false,
            dualBackDone: false,
            dualRefIdFront: null,
            dualRefIdBack: null,
            frontActiveTab: typeof frontActiveTab !== 'undefined' ? frontActiveTab : 1,
            backActiveTab: typeof backActiveTab !== 'undefined' ? backActiveTab : 1
        };
    }

    function dualSaveActiveSheetSnapshot(sheetNo) {
        var s = sheetNo || dualCurrentSheet;
        dualSheets[s] = {
            dualSide: dualSide,
            dualBaseStamp: dualBaseStamp,
            lastCaptureFront: lastCaptureFront,
            lastCaptureBack: lastCaptureBack,
            dualBaseFront: dualBaseFront,
            dualBaseBack: dualBaseBack,
            dualDegFront: dualDegFront,
            dualDegBack: dualDegBack,
            dualBusyFront: false,
            dualBusyBack: false,
            splitFrontA: splitFrontA,
            splitFrontB: splitFrontB,
            splitBackA: splitBackA,
            splitBackB: splitBackB,
            ocrFront1: ocrFront1,
            ocrFront2: ocrFront2,
            ocrBack1: ocrBack1,
            ocrBack2: ocrBack2,
            doneFront1: doneFront1,
            doneFront2: doneFront2,
            doneBack1: doneBack1,
            doneBack2: doneBack2,
            refFront1: refFront1,
            refFront2: refFront2,
            refBack1: refBack1,
            refBack2: refBack2,
            pendingOcrFront: pendingOcrFront,
            pendingOcrBack: pendingOcrBack,
            dualFrontDone: dualFrontDone,
            dualBackDone: dualBackDone,
            dualRefIdFront: dualRefIdFront,
            dualRefIdBack: dualRefIdBack,
            frontActiveTab: typeof frontActiveTab !== 'undefined' ? frontActiveTab : 1,
            backActiveTab: typeof backActiveTab !== 'undefined' ? backActiveTab : 1
        };
    }

    function dualIsSheetReady(sheetNo) {
        if (sheetNo === dualCurrentSheet) {
            return !!(doneFront1 && doneFront2 && doneBack1 && doneBack2 &&
                splitFrontA && splitFrontB && splitBackA && splitBackB);
        }
        var snap = dualSheets[sheetNo];
        if (!snap) return false;
        return !!(snap.doneFront1 && snap.doneFront2 && snap.doneBack1 && snap.doneBack2 &&
            snap.splitFrontA && snap.splitFrontB && snap.splitBackA && snap.splitBackB);
    }

    function dualAreAllSheetsReady() {
        for (var s = 1; s <= dualSheetCount; s++) {
            if (!dualIsSheetReady(s)) return false;
        }
        return true;
    }

    function dualRevokeSnapshot(snap) {
        if (!snap) return;
        [snap.lastCaptureFront, snap.lastCaptureBack, snap.splitFrontA, snap.splitFrontB, snap.splitBackA, snap.splitBackB].forEach(function (c) {
            if (c && c.url) { try { URL.revokeObjectURL(c.url); } catch (e) { } }
        });
    }

    // ===== D1-D3: Pemulihan Draft Lokal Multi-Lembar via IndexedDB (TTL 24 jam, isolasi per NIK/User) =====
    function refResolveDraftScopeKey() {
        try {
            var u = (window.App && typeof window.App.getCurrentUser === 'function') ? window.App.getCurrentUser() : null;
            if (u && (u.id || u.nik || u.username)) {
                return 'ref_draft_u_' + String(u.id || u.nik || u.username);
            }
            var nikEl = document.getElementById('user-nik');
            var nikFull = nikEl ? (nikEl.getAttribute('data-nik-full') || '') : '';
            if (nikFull) return 'ref_draft_u_' + nikFull;
        } catch (e) { }
        return null;
    }

    function refDraftOpenDb() {
        return new Promise(function (resolve, reject) {
            if (typeof window === 'undefined' || !window.indexedDB) {
                reject(new Error('IDB_UNSUPPORTED'));
                return;
            }
            try {
                var req = window.indexedDB.open(REF_DRAFT_DB_NAME, 1);
                req.onupgradeneeded = function (ev) {
                    var db = ev.target.result;
                    if (!db.objectStoreNames.contains(REF_DRAFT_STORE)) {
                        db.createObjectStore(REF_DRAFT_STORE, { keyPath: 'scopeKey' });
                    }
                };
                req.onsuccess = function (ev) { resolve(ev.target.result); };
                req.onerror = function (ev) { reject((ev && ev.target && ev.target.error) || new Error('IDB_OPEN_ERR')); };
            } catch (err) {
                reject(err);
            }
        });
    }

    function refDraftPut(record) {
        return refDraftOpenDb().then(function (db) {
            return new Promise(function (resolve, reject) {
                try {
                    var tx = db.transaction(REF_DRAFT_STORE, 'readwrite');
                    tx.objectStore(REF_DRAFT_STORE).put(record);
                    tx.oncomplete = function () { try { db.close(); } catch (e) { } resolve(true); };
                    tx.onerror = function (ev) { try { db.close(); } catch (e) { } reject((ev && ev.target && ev.target.error) || new Error('IDB_PUT_ERR')); };
                } catch (err) {
                    try { db.close(); } catch (e) { }
                    reject(err);
                }
            });
        });
    }

    function refDraftGet(scopeKey) {
        if (!scopeKey) return Promise.resolve(null);
        return refDraftOpenDb().then(function (db) {
            return new Promise(function (resolve, reject) {
                try {
                    var tx = db.transaction(REF_DRAFT_STORE, 'readonly');
                    var req = tx.objectStore(REF_DRAFT_STORE).get(scopeKey);
                    req.onsuccess = function (ev) { try { db.close(); } catch (e) { } resolve(ev.target.result || null); };
                    req.onerror = function (ev) { try { db.close(); } catch (e) { } reject((ev && ev.target && ev.target.error) || new Error('IDB_GET_ERR')); };
                } catch (err) {
                    try { db.close(); } catch (e) { }
                    reject(err);
                }
            });
        }).catch(function () { return null; });
    }

    function refDraftDelete(scopeKey) {
        if (!scopeKey) return Promise.resolve(false);
        return refDraftOpenDb().then(function (db) {
            return new Promise(function (resolve) {
                try {
                    var tx = db.transaction(REF_DRAFT_STORE, 'readwrite');
                    tx.objectStore(REF_DRAFT_STORE).delete(scopeKey);
                    tx.oncomplete = function () { try { db.close(); } catch (e) { } resolve(true); };
                    tx.onerror = function () { try { db.close(); } catch (e) { } resolve(false); };
                } catch (err) {
                    try { db.close(); } catch (e) { }
                    resolve(false);
                }
            });
        }).catch(function () { return false; });
    }

    function refFormatDraftClock(ts) {
        try {
            var d = new Date(ts || Date.now());
            var hh = (d.getHours() < 10 ? '0' : '') + d.getHours();
            var mm = (d.getMinutes() < 10 ? '0' : '') + d.getMinutes();
            return hh + ':' + mm;
        } catch (e) { return ''; }
    }

    function refSetDraftStatusPill(text, visible) {
        if (!refDraftStatusPillEl) refDraftStatusPillEl = document.getElementById('ref-draft-status-pill');
        if (!refDraftStatusPillEl) return;
        if (visible && text) {
            refDraftStatusPillEl.textContent = text;
            refDraftStatusPillEl.classList.remove('hidden');
        } else {
            refDraftStatusPillEl.classList.add('hidden');
        }
    }

    function refPackCapture(cap) {
        if (!cap || !cap.blob) return null;
        return {
            blob: cap.blob,
            meta: {
                filename: cap.filename || '',
                templateId: cap.templateId || 'AUTO',
                templateName: cap.templateName || 'Auto-Detected',
                widthCm: cap.widthCm || 3.5,
                heightCm: cap.heightCm || 9.0,
                widthPx: cap.widthPx || 0,
                heightPx: cap.heightPx || 0,
                filesize: cap.filesize || cap.blob.size || 0,
                side: cap.side || null,
                splitIdx: cap.splitIdx || null
            }
        };
    }

    function refUnpackCapture(packed) {
        if (!packed || !packed.blob) return null;
        var m = packed.meta || {};
        return {
            blob: packed.blob,
            url: URL.createObjectURL(packed.blob),
            filename: m.filename || '',
            templateId: m.templateId || 'AUTO',
            templateName: m.templateName || 'Auto-Detected',
            widthCm: m.widthCm || 3.5,
            heightCm: m.heightCm || 9.0,
            widthPx: m.widthPx || 0,
            heightPx: m.heightPx || 0,
            filesize: m.filesize || packed.blob.size || 0,
            side: m.side || null,
            splitIdx: m.splitIdx || null
        };
    }

    function refCanvasToBlob(canvas) {
        return new Promise(function (resolve) {
            if (!canvas || typeof canvas.toBlob !== 'function') { resolve(null); return; }
            try {
                canvas.toBlob(function (b) { resolve(b || null); }, 'image/png');
            } catch (e) { resolve(null); }
        });
    }

    function refBlobToCanvas(blob) {
        return new Promise(function (resolve) {
            if (!blob) { resolve(null); return; }
            var u = null;
            try { u = URL.createObjectURL(blob); } catch (e) { resolve(null); return; }
            var img = new Image();
            img.onload = function () {
                try {
                    var c = document.createElement('canvas');
                    c.width = img.naturalWidth || img.width || 1;
                    c.height = img.naturalHeight || img.height || 1;
                    c.getContext('2d').drawImage(img, 0, 0);
                    resolve(c);
                } catch (e) {
                    resolve(null);
                } finally {
                    try { URL.revokeObjectURL(u); } catch (ex) { }
                }
            };
            img.onerror = function () {
                try { URL.revokeObjectURL(u); } catch (ex) { }
                resolve(null);
            };
            img.src = u;
        });
    }

    function refClonePlainOcr(ocr) {
        if (!ocr) return null;
        try { return JSON.parse(JSON.stringify(ocr)); } catch (e) { return null; }
    }

    function refSerializeAllSheets() {
        dualSaveActiveSheetSnapshot(dualCurrentSheet);
        var tasks = [];
        var outSheets = {};
        var hasAnyCapture = false;
        for (var s = 1; s <= dualSheetCount; s++) {
            (function (sheetNo) {
                var snap = dualSheets[sheetNo];
                if (!snap || (!snap.lastCaptureFront && !snap.lastCaptureBack)) return;
                hasAnyCapture = true;
                var entry = {
                    dualSide: snap.dualSide || 'front',
                    dualBaseStamp: snap.dualBaseStamp || null,
                    dualDegFront: snap.dualDegFront || 0,
                    dualDegBack: snap.dualDegBack || 0,
                    frontPacked: refPackCapture(snap.lastCaptureFront),
                    backPacked: refPackCapture(snap.lastCaptureBack),
                    baseFrontBlob: null,
                    baseBackBlob: null,
                    splitFrontAPacked: refPackCapture(snap.splitFrontA),
                    splitFrontBPacked: refPackCapture(snap.splitFrontB),
                    splitBackAPacked: refPackCapture(snap.splitBackA),
                    splitBackBPacked: refPackCapture(snap.splitBackB),
                    ocrFront1: refClonePlainOcr(snap.ocrFront1),
                    ocrFront2: refClonePlainOcr(snap.ocrFront2),
                    ocrBack1: refClonePlainOcr(snap.ocrBack1),
                    ocrBack2: refClonePlainOcr(snap.ocrBack2),
                    doneFront1: !!snap.doneFront1,
                    doneFront2: !!snap.doneFront2,
                    doneBack1: !!snap.doneBack1,
                    doneBack2: !!snap.doneBack2,
                    dualFrontDone: !!snap.dualFrontDone,
                    dualBackDone: !!snap.dualBackDone
                };
                outSheets[sheetNo] = entry;
                if (snap.dualBaseFront && (snap.dualDegFront || 0) !== 0) {
                    tasks.push(refCanvasToBlob(snap.dualBaseFront).then(function (b) { entry.baseFrontBlob = b; }));
                }
                if (snap.dualBaseBack && (snap.dualDegBack || 0) !== 0) {
                    tasks.push(refCanvasToBlob(snap.dualBaseBack).then(function (b) { entry.baseBackBlob = b; }));
                }
            })(s);
        }
        return Promise.all(tasks).then(function () {
            return hasAnyCapture ? outSheets : null;
        });
    }

    function refSaveDraftNow() {
        if (refDraftRestoring) return Promise.resolve(false);
        var scopeKey = refResolveDraftScopeKey();
        if (!scopeKey) return Promise.resolve(false);
        return refSerializeAllSheets().then(function (sheetsMap) {
            if (!sheetsMap) return false;
            var now = Date.now();
            var record = {
                scopeKey: scopeKey,
                templateId: (selectedTemplate && selectedTemplate.id) || 'AUTO',
                templateName: (selectedTemplate && selectedTemplate.name) || 'Auto-Detected',
                templateWidth: (selectedTemplate && selectedTemplate.width) || 35,
                templateHeight: (selectedTemplate && selectedTemplate.height) || 90,
                dualSetKey: dualSetKey || null,
                dualSheetCount: dualSheetCount || 1,
                dualCurrentSheet: dualCurrentSheet || 1,
                savedAt: now,
                sheets: sheetsMap
            };
            return refDraftPut(record).then(function () {
                refPendingDraft = record;
                refSetDraftStatusPill('Draft tersimpan otomatis · ' + refFormatDraftClock(now), true);
                return true;
            });
        }).catch(function () { return false; });
    }

    function refScheduleDraftSave() {
        if (refDraftRestoring) return;
        if (refDraftSaveTimer) { try { clearTimeout(refDraftSaveTimer); } catch (e) { } }
        refDraftSaveTimer = setTimeout(function () {
            refDraftSaveTimer = null;
            refSaveDraftNow();
        }, 200);
    }

    function refClearSavedDraft() {
        if (refDraftSaveTimer) { try { clearTimeout(refDraftSaveTimer); } catch (e) { } refDraftSaveTimer = null; }
        refPendingDraft = null;
        refSetDraftStatusPill('', false);
        if (refDraftBannerEl) refDraftBannerEl.classList.add('hidden');
        var scopeKey = refResolveDraftScopeKey();
        if (!scopeKey) return Promise.resolve(false);
        return refDraftDelete(scopeKey);
    }

    function refCheckSavedDraftBanner() {
        var scopeKey = refResolveDraftScopeKey();
        if (!scopeKey) return;
        refDraftGet(scopeKey).then(function (record) {
            if (!record || !record.sheets || !record.savedAt) {
                if (refDraftBannerEl) refDraftBannerEl.classList.add('hidden');
                refPendingDraft = null;
                return;
            }
            if ((Date.now() - record.savedAt) > REF_DRAFT_TTL_MS) {
                refDraftDelete(scopeKey);
                if (refDraftBannerEl) refDraftBannerEl.classList.add('hidden');
                refPendingDraft = null;
                return;
            }
            var sCount = Math.max(1, parseInt(record.dualSheetCount, 10) || 1);
            var readySheets = 0;
            for (var s = 1; s <= sCount; s++) {
                var sh = record.sheets[s];
                if (sh && sh.doneFront1 && sh.doneFront2 && sh.doneBack1 && sh.doneBack2 &&
                    sh.splitFrontAPacked && sh.splitFrontBPacked && sh.splitBackAPacked && sh.splitBackBPacked) {
                    readySheets++;
                }
            }
            refPendingDraft = record;
            if (refDraftInfoEl) {
                refDraftInfoEl.textContent = sCount + ' Lembar · ' + readySheets + '/' + sCount +
                    ' lembar selesai OCR · tersimpan otomatis pukul ' + refFormatDraftClock(record.savedAt) + '.';
            }
            if (refDraftBannerEl) refDraftBannerEl.classList.remove('hidden');
        });
    }

    function dualRestoreDraft() {
        if (!refPendingDraft || refDraftRestoring) return;
        refDraftRestoring = true;
        if (refDraftRestoreBtnEl) { refDraftRestoreBtnEl.disabled = true; refDraftRestoreBtnEl.textContent = 'Memulihkan...'; }
        var draft = refPendingDraft;
        var sCount = Math.max(1, Math.min(4, parseInt(draft.dualSheetCount, 10) || 1));
        var targetSheet = Math.max(1, Math.min(sCount, parseInt(draft.dualCurrentSheet, 10) || 1));

        selectedTemplate = {
            id: draft.templateId || 'AUTO',
            name: draft.templateName || 'Auto-Detected',
            width: draft.templateWidth || 35,
            height: draft.templateHeight || 90
        };
        persistSelection();
        if (templateInfoEl) templateInfoEl.textContent = 'Mode: Auto-Detect Label';
        updateGuideBadge();
        if (menuStep) menuStep.classList.add('hidden');
        if (templateStep) templateStep.classList.add('hidden');
        if (typeof hideChoosePanel === 'function') hideChoosePanel();
        if (window.ManualReferenceUI && typeof window.ManualReferenceUI.hide === 'function') {
            window.ManualReferenceUI.hide();
        }
        if (scanStep) scanStep.classList.remove('hidden');
        if (stepIndicator) stepIndicator.textContent = 'Live Scan';
        if (refDraftBannerEl) refDraftBannerEl.classList.add('hidden');

        dualResetAll();
        dualSheetCount = sCount;
        dualSetKey = draft.dualSetKey || (sCount > 1 ? dualEnsureSetKey() : null);
        dualRenderSheetCountButtons();

        var canvasTasks = [];
        for (var s = 1; s <= sCount; s++) {
            (function (sheetNo) {
                var sh = draft.sheets && draft.sheets[sheetNo];
                if (!sh) return;
                var snap = dualEmptySheetSnapshot();
                snap.dualSide = sh.dualSide || 'front';
                snap.dualBaseStamp = sh.dualBaseStamp || null;
                snap.dualDegFront = sh.dualDegFront || 0;
                snap.dualDegBack = sh.dualDegBack || 0;
                snap.lastCaptureFront = refUnpackCapture(sh.frontPacked);
                snap.lastCaptureBack = refUnpackCapture(sh.backPacked);
                snap.splitFrontA = refUnpackCapture(sh.splitFrontAPacked);
                snap.splitFrontB = refUnpackCapture(sh.splitFrontBPacked);
                snap.splitBackA = refUnpackCapture(sh.splitBackAPacked);
                snap.splitBackB = refUnpackCapture(sh.splitBackBPacked);
                snap.ocrFront1 = refClonePlainOcr(sh.ocrFront1);
                snap.ocrFront2 = refClonePlainOcr(sh.ocrFront2);
                snap.ocrBack1 = refClonePlainOcr(sh.ocrBack1);
                snap.ocrBack2 = refClonePlainOcr(sh.ocrBack2);
                snap.doneFront1 = !!sh.doneFront1;
                snap.doneFront2 = !!sh.doneFront2;
                snap.doneBack1 = !!sh.doneBack1;
                snap.doneBack2 = !!sh.doneBack2;
                snap.dualFrontDone = !!sh.dualFrontDone;
                snap.dualBackDone = !!sh.dualBackDone;
                dualSheets[sheetNo] = snap;

                var fBaseBlob = sh.baseFrontBlob || (sh.frontPacked && sh.frontPacked.blob) || null;
                if (fBaseBlob) {
                    canvasTasks.push(refBlobToCanvas(fBaseBlob).then(function (c) {
                        snap.dualBaseFront = c;
                        if (sheetNo === dualCurrentSheet) { dualBaseFront = c; dualSetRotateUI('front', !!c); }
                    }));
                }
                var bBaseBlob = sh.baseBackBlob || (sh.backPacked && sh.backPacked.blob) || null;
                if (bBaseBlob) {
                    canvasTasks.push(refBlobToCanvas(bBaseBlob).then(function (c) {
                        snap.dualBaseBack = c;
                        if (sheetNo === dualCurrentSheet) { dualBaseBack = c; dualSetRotateUI('back', !!c); }
                    }));
                }
            })(s);
        }

        Promise.all(canvasTasks).then(function () {
            dualSwitchSheet(targetSheet, true);
            refDraftRestoring = false;
            refSetDraftStatusPill('Draft dipulihkan · ' + refFormatDraftClock(draft.savedAt), true);
            dualShowSaveFeedback('Draft berhasil dipulihkan (' + sCount + ' lembar). Lanjutkan scan atau Simpan Set.', false);
            if (refDraftRestoreBtnEl) { refDraftRestoreBtnEl.disabled = false; refDraftRestoreBtnEl.textContent = 'Pulihkan Draft'; }
        }).catch(function () {
            refDraftRestoring = false;
            if (refDraftRestoreBtnEl) { refDraftRestoreBtnEl.disabled = false; refDraftRestoreBtnEl.textContent = 'Pulihkan Draft'; }
        });
    }

    function dualRenderSheetCountButtons() {
        var btns = document.querySelectorAll('.dual-sheet-count-btn');
        var activeCls = 'dual-sheet-count-btn px-3 py-1.5 rounded-xl text-xs font-semibold border bg-[#0284C7] text-white border-[#0284C7] transition';
        var idleCls = 'dual-sheet-count-btn px-3 py-1.5 rounded-xl text-xs font-semibold border border-[#6C757D]/40 bg-white text-[#212529] transition hover:bg-[#E9ECEF]';
        for (var i = 0; i < btns.length; i++) {
            var n = parseInt(btns[i].getAttribute('data-sheet-count'), 10) || 1;
            btns[i].className = (n === dualSheetCount) ? activeCls : idleCls;
        }
    }

    function dualRenderSheetStepper() {
        if (!dualSheetStepperWrapEl || !dualSheetStepperEl) return;
        if (dualSheetCount <= 1) {
            dualSheetStepperWrapEl.classList.add('hidden');
            dualSheetStepperEl.innerHTML = '';
            return;
        }
        dualSheetStepperWrapEl.classList.remove('hidden');
        if (dualSheetProgressLabelEl) {
            dualSheetProgressLabelEl.textContent = 'Lembar ' + dualCurrentSheet + ' dari ' + dualSheetCount;
        }
        dualSheetStepperEl.innerHTML = '';
        for (var s = 1; s <= dualSheetCount; s++) {
            (function (sheetNo) {
                var btn = document.createElement('button');
                btn.type = 'button';
                var ready = dualIsSheetReady(sheetNo);
                var snap = (sheetNo === dualCurrentSheet)
                    ? { lastCaptureFront: lastCaptureFront, lastCaptureBack: lastCaptureBack }
                    : (dualSheets[sheetNo] || {});
                var partial = !ready && !!(snap.lastCaptureFront || snap.lastCaptureBack);
                var base = 'px-3 py-1 rounded-full border text-xs font-semibold transition cursor-pointer ';
                if (sheetNo === dualCurrentSheet) {
                    btn.className = base + 'bg-[#0284C7] text-white border-[#0284C7]';
                } else if (ready) {
                    btn.className = base + 'bg-white text-[#212529] border-emerald-400 hover:bg-emerald-50';
                } else if (partial) {
                    btn.className = base + 'bg-amber-50 text-amber-800 border-amber-300 hover:bg-amber-100';
                } else {
                    btn.className = base + 'bg-white text-[#6C757D] border-[#6C757D]/30 hover:bg-[#F8F9FA]';
                }
                btn.textContent = 'Lembar ' + sheetNo + (ready ? ' ✓' : '');
                btn.addEventListener('click', function () {
                    dualSwitchSheet(sheetNo);
                });
                dualSheetStepperEl.appendChild(btn);
            })(s);
        }
    }

    function dualSetSheetCount(count) {
        var n = Math.max(1, Math.min(4, parseInt(count, 10) || 1));
        if (n === dualSheetCount) return;
        if (dualGetBusy('front') || dualGetBusy('back')) {
            dualShowSaveFeedback('Tunggu proses OCR saat ini selesai sebelum mengubah jumlah lembar.', true);
            return;
        }
        dualSaveActiveSheetSnapshot(dualCurrentSheet);
        // Bersihkan lembar di luar batas baru
        Object.keys(dualSheets).forEach(function (k) {
            var num = parseInt(k, 10);
            if (num > n) {
                dualRevokeSnapshot(dualSheets[k]);
                delete dualSheets[k];
            }
        });
        dualSheetCount = n;
        if (dualSheetCount > 1) {
            dualEnsureSetKey();
        }
        dualRenderSheetCountButtons();
        if (dualCurrentSheet > dualSheetCount) {
            dualSwitchSheet(dualSheetCount, true);
        } else {
            dualRenderSheetStepper();
            dualUpdateSaveState();
            dualSetStageInfo(dualSide === 'done' ? (dualIsSheetReady(dualCurrentSheet) ? 'dual-ok' : 'dual-review') : dualSide);
        }
        refScheduleDraftSave();
    }

    function dualSwitchSheet(targetSheet, skipSaveCurrent) {
        var target = Math.max(1, Math.min(dualSheetCount, parseInt(targetSheet, 10) || 1));
        if (target === dualCurrentSheet && !skipSaveCurrent) return;
        if (dualGetBusy('front') || dualGetBusy('back')) {
            dualShowSaveFeedback('Tunggu proses Deteksi & OCR lembar saat ini selesai.', true);
            return;
        }
        if (!skipSaveCurrent) {
            dualSaveActiveSheetSnapshot(dualCurrentSheet);
        }
        dualCurrentSheet = target;
        var snap = dualSheets[target] || dualEmptySheetSnapshot();
        dualSide = snap.dualSide || 'front';
        dualBaseStamp = snap.dualBaseStamp || null;
        lastCaptureFront = snap.lastCaptureFront || null;
        lastCaptureBack = snap.lastCaptureBack || null;
        dualBaseFront = snap.dualBaseFront || null;
        dualBaseBack = snap.dualBaseBack || null;
        dualDegFront = snap.dualDegFront || 0;
        dualDegBack = snap.dualDegBack || 0;
        dualBusyFront = false;
        dualBusyBack = false;
        splitFrontA = snap.splitFrontA || null;
        splitFrontB = snap.splitFrontB || null;
        splitBackA = snap.splitBackA || null;
        splitBackB = snap.splitBackB || null;
        ocrFront1 = snap.ocrFront1 || null;
        ocrFront2 = snap.ocrFront2 || null;
        ocrBack1 = snap.ocrBack1 || null;
        ocrBack2 = snap.ocrBack2 || null;
        doneFront1 = !!snap.doneFront1;
        doneFront2 = !!snap.doneFront2;
        doneBack1 = !!snap.doneBack1;
        doneBack2 = !!snap.doneBack2;
        refFront1 = snap.refFront1 || null;
        refFront2 = snap.refFront2 || null;
        refBack1 = snap.refBack1 || null;
        refBack2 = snap.refBack2 || null;
        pendingOcrFront = snap.pendingOcrFront || null;
        pendingOcrBack = snap.pendingOcrBack || null;
        dualFrontDone = !!snap.dualFrontDone;
        dualBackDone = !!snap.dualBackDone;
        dualRefIdFront = snap.dualRefIdFront || null;
        dualRefIdBack = snap.dualRefIdBack || null;
        dualSyncSplitAggregates();

        // Sinkron UI panel review / kamera tanpa revoke blob URLs milik sheet lain
        splitResetPanels('front');
        splitResetPanels('back');
        if (dualResFrontImg1El) dualResFrontImg1El.removeAttribute('src');
        if (dualResFrontImg2El) dualResFrontImg2El.removeAttribute('src');
        if (dualResBackImg1El) dualResBackImg1El.removeAttribute('src');
        if (dualResBackImg2El) dualResBackImg2El.removeAttribute('src');
        if (dualResFrontText1El) dualResFrontText1El.textContent = '-';
        if (dualResFrontText2El) dualResFrontText2El.textContent = '-';
        if (dualResBackText1El) dualResBackText1El.textContent = '-';
        if (dualResBackText2El) dualResBackText2El.textContent = '-';
        dualSetBadge(dualFrontBadgeEl, (doneFront1 && doneFront2) ? 'success' : 'idle', (doneFront1 && doneFront2) ? 'success' : 'idle');
        dualSetBadge(dualBackBadgeEl, (doneBack1 && doneBack2) ? 'success' : 'idle', (doneBack1 && doneBack2) ? 'success' : 'idle');
        if (dualProcessAllFeedbackEl) { dualProcessAllFeedbackEl.textContent = ''; }
        if (dualSaveFeedbackEl) { dualSaveFeedbackEl.textContent = ''; }

        dualUpdateDegLabels();

        if (lastCaptureFront && lastCaptureBack) {
            dualSide = 'done';
            dualEnterDualResult();
        } else {
            if (dualResultCardEl) dualResultCardEl.classList.add('hidden');
            if (dualFrontMiniEl) dualFrontMiniEl.classList.add('hidden');
            try { dualHideBackMini(); } catch (e) { }
            try { dualHideBackLoading(); } catch (e) { }
            if (resultCard) resultCard.classList.add('hidden');
            if (scanHeader) scanHeader.classList.remove('hidden');
            if (captureBtn) captureBtn.disabled = false;
            dualSide = lastCaptureFront ? 'back' : 'front';
            dualApplyStageToCamera();
            dualSetStageInfo(dualSide);
            if (cameraCard) cameraCard.classList.remove('hidden');
            var hasLiveStream = false;
            try {
                hasLiveStream = !!(activeStream && activeStream.getVideoTracks && activeStream.getVideoTracks().some(function (t) { return t.readyState === 'live'; }));
            } catch (e) { hasLiveStream = false; }
            if (hasLiveStream) {
                if (videoEl && videoEl.srcObject !== activeStream) videoEl.srcObject = activeStream;
                if (startBtn) startBtn.classList.add('hidden');
                try { drawGuide(); } catch (e) { }
            } else {
                try { startCamera(); } catch (e) { }
            }
            if (cameraCard && cameraCard.scrollIntoView) {
                try { cameraCard.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (e) { }
            }
        }
        dualRenderSheetStepper();
        dualUpdateSaveState();
        refScheduleDraftSave();
    }

    function dualResetAll() {
        dualSide = 'front';
        dualFrontDone = false; dualBackDone = false;
        pendingOcrFront = null; pendingOcrBack = null;
        dualRefIdFront = null; dualRefIdBack = null;
        try { if (dualOcrAbortFront) dualOcrAbortFront.abort(); } catch (e) { }
        try { if (dualOcrAbortBack) dualOcrAbortBack.abort(); } catch (e) { }
        dualOcrAbortFront = null; dualOcrAbortBack = null;
        if (lastCaptureFront && lastCaptureFront.url) { try { URL.revokeObjectURL(lastCaptureFront.url); } catch (e) { } }
        if (lastCaptureBack && lastCaptureBack.url) { try { URL.revokeObjectURL(lastCaptureBack.url); } catch (e) { } }
        lastCaptureFront = null; lastCaptureBack = null;
        try { splitAbortAll('front'); splitAbortAll('back'); } catch (e) { }
        splitRevokeSide('front'); splitRevokeSide('back');
        splitResetPanels('front'); splitResetPanels('back');
        ocrFront1 = null; ocrFront2 = null; ocrBack1 = null; ocrBack2 = null;
        refFront1 = null; refFront2 = null; refBack1 = null; refBack2 = null;
        dualSyncSplitAggregates();
        dualBaseFront = null; dualBaseBack = null;
        dualDegFront = 0; dualDegBack = 0; dualBusyFront = false; dualBusyBack = false;
        dualSplitRev = { front: 0, back: 0 };
        dualSideDoneCallbacks = { front: null, back: null };
        dualBaseStamp = null;
        dualSetKey = null;
        dualCurrentSheet = 1;
        Object.keys(dualSheets).forEach(function (k) {
            dualRevokeSnapshot(dualSheets[k]);
        });
        dualSheets = {};
        if (dualSheetCount > 1) dualEnsureSetKey();
        dualRenderSheetCountButtons();
        dualRenderSheetStepper();
        if (dualFrontMiniEl) dualFrontMiniEl.classList.add('hidden');
        if (dualResultCardEl) dualResultCardEl.classList.add('hidden');
        try { if (typeof dualHideBackLoading === 'function') dualHideBackLoading(); } catch (e) { }
        try { if (typeof dualHideBackMini === 'function') dualHideBackMini(); } catch (e) { }
        if (dualNextToBackEl) dualNextToBackEl.disabled = true;
        if (typeof dualNextToResultEl !== 'undefined' && dualNextToResultEl) dualNextToResultEl.disabled = true;
        if (dualSaveBtnEl) dualSaveBtnEl.disabled = true;
        if (dualSaveBtnTextEl) dualSaveBtnTextEl.textContent = 'Simpan 4 Label';
        if (dualSaveFeedbackEl) { dualSaveFeedbackEl.textContent = ''; dualSaveFeedbackEl.className = 'text-xs font-medium text-[#6C757D]'; }
        if (dualMiniFeedbackEl) dualMiniFeedbackEl.textContent = '';
        try { dualShowBackMiniFeedback('', false); } catch (e) { }
        dualSetBadge(dualFrontBadgeEl, 'idle', 'idle');
        dualSetBadge(dualBackBadgeEl, 'idle', 'idle');
        if (resultCard) resultCard.classList.add('hidden');
        try { dualUpdateDegLabels(); } catch (e) { }
        try { dualSetRotateUI('front', false); dualSetRotateUI('back', false); } catch (e) { }
        try { dualSetProcessUI('front', false); dualSetProcessUI('back', false); } catch (e) { }
        dualSetStepper();
        dualSetStageInfo('front');
        dualApplyStageToCamera();
        refSetDraftStatusPill('', false);
    }

    function dualShowMiniFeedback(msg, isError) {
        if (!dualMiniFeedbackEl) return;
        dualMiniFeedbackEl.textContent = msg || '';
        dualMiniFeedbackEl.className = 'text-xs font-medium ' + (isError ? 'text-[#E04438]' : 'text-[#6C757D]');
    }

    function dualShowSaveFeedback(msg, isError) {
        if (!dualSaveFeedbackEl) return;
        dualSaveFeedbackEl.textContent = msg || '';
        dualSaveFeedbackEl.className = 'text-xs font-medium ' + (isError ? 'text-[#E04438]' : 'text-[#6C757D]');
    }

    function dualUpdateBackLoadingTimer() {
        if (!dualBackLoadingSecsEl || !dualBackLoadingStart) return;
        var elapsed = Math.floor((Date.now() - dualBackLoadingStart) / 1000);
        dualBackLoadingSecsEl.textContent = elapsed + 's';
    }

    function dualShowBackLoading(cap) {
        if (dualFrontMiniEl) dualFrontMiniEl.classList.add('hidden');
        if (typeof dualHideBackMini === 'function') { try { dualHideBackMini(); } catch (e) { } }
        if (dualResultCardEl) dualResultCardEl.classList.add('hidden');
        if (dualBackLoadingEl) dualBackLoadingEl.classList.remove('hidden');
        if (cap) {
            if (dualBackThumbEl) dualBackThumbEl.src = cap.url;
            if (dualBackLoadingFileEl) dualBackLoadingFileEl.textContent = cap.filename + ' - ' + cap.widthPx + 'x' + cap.heightPx + 'px';
        }
        dualBackLoadingStart = Date.now();
        if (dualBackLoadingTimer) { try { clearInterval(dualBackLoadingTimer); } catch (e) { } }
        dualUpdateBackLoadingTimer();
        try { dualBackLoadingTimer = setInterval(dualUpdateBackLoadingTimer, 1000); } catch (e) { }
        if (dualBackLoadingEl && dualBackLoadingEl.scrollIntoView) {
            try { dualBackLoadingEl.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (e) { }
        }
    }

    function dualHideBackLoading() {
        if (dualBackLoadingTimer) { try { clearInterval(dualBackLoadingTimer); } catch (e) { } dualBackLoadingTimer = null; }
        dualBackLoadingStart = 0;
        if (dualBackLoadingEl) dualBackLoadingEl.classList.add('hidden');
    }

    function dualUpdateFrontMini() {
        if (!dualFrontMiniEl) return;
        if (lastCaptureFront) {
            dualFrontMiniEl.classList.remove('hidden');
            if (dualFrontThumbEl) dualFrontThumbEl.src = lastCaptureFront.url;
            if (frontReviewImgEl && lastCaptureFront.url) {
                frontReviewImgEl.src = lastCaptureFront.annotatedUrl || lastCaptureFront.url;
            }
            if (dualFrontMetaEl && selectedTemplate) {
                // Pakai angka rotated vertical dari capture (3.5 x 16 cm), bukan guide horizontal.
                var sizeTxt = lastCaptureFront.widthCm + ' x ' + lastCaptureFront.heightCm + ' cm';
                dualFrontMetaEl.textContent = selectedTemplate.id + ' - ' + selectedTemplate.name + ' - ' + sizeTxt + ' - ' + lastCaptureFront.filename;
            }
        } else {
            dualFrontMiniEl.classList.add('hidden');
        }
    }

    function dualUpdateResultMeta() {
        if (!dualResultMetaEl) return;
        var t = selectedTemplate ? (selectedTemplate.id + ' - ' + selectedTemplate.name) : '-';
        var f1 = splitFrontA ? splitFrontA.filename : (lastCaptureFront ? lastCaptureFront.filename : '-');
        var f2 = splitFrontB ? splitFrontB.filename : '-';
        var b1 = splitBackA ? splitBackA.filename : (lastCaptureBack ? lastCaptureBack.filename : '-');
        var b2 = splitBackB ? splitBackB.filename : '-';
        dualResultMetaEl.textContent = 'Template: ' + t + ' - Front: ' + f1 + ' + ' + f2 + ' - Back: ' + b1 + ' + ' + b2;
    }

    function dualProcessAll() {
        if (dualGetBusy('front') || dualGetBusy('back')) return;
        if (!lastCaptureFront || !lastCaptureBack) {
            if (dualProcessAllFeedbackEl) {
                dualProcessAllFeedbackEl.textContent = 'Capture sisi depan dan belakang belum lengkap.';
                dualProcessAllFeedbackEl.className = 'text-xs font-semibold text-[#E04438]';
            }
            return;
        }

        if (dualProcessAllBtnEl) dualProcessAllBtnEl.disabled = true;
        if (dualProcessAllFeedbackEl) {
            dualProcessAllFeedbackEl.textContent = 'Memproses Deteksi & OCR (Front & Back)...';
            dualProcessAllFeedbackEl.className = 'text-xs font-semibold text-sky-600';
        }

        // Proses sekuensial: Front (Detect + OCR 1 -> 2) lalu Back (Detect + OCR 1 -> 2)
        // agar antrean GPU (OCR_GPU_WORKERS=1) tidak menumpuk & bebas 429 burst.
        dualProcessSide('front', function () {
            dualProcessSide('back');
        });
    }

    function dualUpdateProcessAllState() {
        var busy = dualGetBusy('front') || dualGetBusy('back');
        if (dualProcessAllBtnEl) {
            dualProcessAllBtnEl.disabled = busy || !lastCaptureFront || !lastCaptureBack;
        }
        if (dualProcessAllTextEl) {
            if (busy) dualProcessAllTextEl.textContent = 'Sedang Memproses...';
            else dualProcessAllTextEl.textContent = 'Proses Semua (Deteksi & OCR)';
        }
        if (dualProcessAllFeedbackEl) {
            var allDone = doneFront1 && doneFront2 && doneBack1 && doneBack2;
            if (busy) {
                dualProcessAllFeedbackEl.textContent = 'Sedang mendeteksi region & OCR...';
                dualProcessAllFeedbackEl.className = 'text-xs font-semibold text-sky-600';
            } else if (allDone) {
                dualProcessAllFeedbackEl.textContent = 'Semua 4 label selesai diproses! Periksa hasil lalu Simpan.';
                dualProcessAllFeedbackEl.className = 'text-xs font-semibold text-emerald-600';
            }
        }
    }

    function dualUpdateSaveState() {
        var currentReady = !!(doneFront1 && doneFront2 && doneBack1 && doneBack2 &&
            splitFrontA && splitFrontB && splitBackA && splitBackB);
        var allReady = dualAreAllSheetsReady();
        var busy = dualGetBusy('front') || dualGetBusy('back');
        if (dualSaveBtnEl) dualSaveBtnEl.disabled = !allReady;
        if (dualSaveBtnTextEl) {
            dualSaveBtnTextEl.textContent = dualSheetCount > 1
                ? ('Simpan Set (' + dualSheetCount + ' Lembar)')
                : 'Simpan 4 Label';
        }
        if (dualPrevSheetBtnEl) {
            if (dualSheetCount > 1 && dualCurrentSheet > 1) {
                dualPrevSheetBtnEl.classList.remove('hidden');
                dualPrevSheetBtnEl.disabled = busy;
            } else {
                dualPrevSheetBtnEl.classList.add('hidden');
            }
        }
        if (dualNextSheetBtnEl) {
            if (dualSheetCount > 1 && dualCurrentSheet < dualSheetCount) {
                dualNextSheetBtnEl.classList.remove('hidden');
                dualNextSheetBtnEl.disabled = !currentReady || busy;
                if (dualNextSheetTextEl) {
                    dualNextSheetTextEl.textContent = 'Lanjut ke Lembar ' + (dualCurrentSheet + 1) + ' \u2192';
                }
            } else {
                dualNextSheetBtnEl.classList.add('hidden');
            }
        }
        if (dualNextToBackEl && dualSide === 'front') dualNextToBackEl.disabled = !lastCaptureFront;
        if (typeof dualNextToResultEl !== 'undefined' && dualNextToResultEl) dualNextToResultEl.disabled = !(lastCaptureFront && lastCaptureBack);
        dualSetStepper();
        dualRenderSheetStepper();
        dualUpdateProcessAllState();
    }

    function dataUrlToBlob(dataUrl) {
        if (!dataUrl) return null;
        try {
            var parts = dataUrl.split(',');
            var mime = (parts[0].match(/:(.*?);/) || ['', 'image/png'])[1];
            var bstr = atob(parts[1]);
            var n = bstr.length;
            var u8arr = new Uint8Array(n);
            while (n--) {
                u8arr[n] = bstr.charCodeAt(n);
            }
            return new Blob([u8arr], { type: mime });
        } catch (e) {
            console.error('[AUTO-DETECT] dataUrlToBlob error:', e);
            return null;
        }
    }

    function dualOnCaptureClick() {
        if (!selectedTemplate) {
            selectedTemplate = { id: 'AUTO', name: 'Auto-Detected', width: 35, height: 90 };
        }
        if (!activeStream || !videoEl || !videoEl.videoWidth || videoEl.readyState < 2) {
            showCaptureFeedback('Camera is not ready yet.', true);
            return;
        }
        if (dualSide === 'done') return;
        if (captureBtn) captureBtn.disabled = true;
        try {
            dualCaptureForSide(dualSide);
        } catch (e) {
            if (captureBtn) captureBtn.disabled = false;
            showCaptureFeedback('Capture failed. Please try again.', true);
        }
    }

    function applyDetectedSlots(side, fullBlob, data) {
        if (!data || !data.slots || data.slots.length < 2) {
            if (captureBtn) captureBtn.disabled = false;
            showCaptureFeedback('Gagal mendeteksi 2 label. Silakan coba lagi.', true);
            return;
        }

        var slot1 = data.slots[0];
        var slot2 = data.slots[1];
        var blob1 = dataUrlToBlob(slot1.crop_data_url);
        var blob2 = dataUrlToBlob(slot2.crop_data_url);

        if (!blob1 || !blob2) {
            if (captureBtn) captureBtn.disabled = false;
            showCaptureFeedback('Gagal memproses potongan gambar.', true);
            return;
        }

        dualEnsureBaseStamp();
        var now = new Date();
        var tId = (selectedTemplate && selectedTemplate.id) || 'AUTO';
        var tName = (selectedTemplate && selectedTemplate.name) || 'Auto-Detected';

        var cap = {
            blob: fullBlob,
            url: URL.createObjectURL(fullBlob),
            annotatedUrl: data.annotated_preview || null,
            filename: dualBuildFilename(side),
            templateId: tId,
            templateName: tName,
            widthCm: 3.5,
            heightCm: 9.0,
            widthPx: data.image_width || (videoEl ? videoEl.videoWidth : 1280),
            heightPx: data.image_height || (videoEl ? videoEl.videoHeight : 720),
            filesize: fullBlob.size,
            capturedAt: now
        };

        var cap1 = {
            blob: blob1,
            url: URL.createObjectURL(blob1),
            filename: dualBuildSplitFilename(side, 1),
            templateId: tId,
            templateName: tName,
            widthCm: 3.5,
            heightCm: 9.0,
            widthPx: slot1.w,
            heightPx: slot1.h,
            filesize: blob1.size,
            capturedAt: now
        };

        var cap2 = {
            blob: blob2,
            url: URL.createObjectURL(blob2),
            filename: dualBuildSplitFilename(side, 2),
            templateId: tId,
            templateName: tName,
            widthCm: 3.5,
            heightCm: 9.0,
            widthPx: slot2.w,
            heightPx: slot2.h,
            filesize: blob2.size,
            capturedAt: now
        };

        splitSetCap(side, 1, cap1);
        splitSetCap(side, 2, cap2);
        splitSetOcr(side, 1, null);
        splitSetOcr(side, 2, null);
        splitSetDone(side, 1, false);
        splitSetDone(side, 2, false);

        var inDualReview = (dualSide === 'done')
            || !!(dualResultCardEl && !dualResultCardEl.classList.contains('hidden'))
            || !!(lastCaptureFront && lastCaptureBack);

        if (side === 'front') {
            dualRevokeSide('front');
            lastCaptureFront = cap;
            pendingOcrFront = null;
            dualFrontDone = false;
            dualSetBadge(dualFrontBadgeEl, 'processing', 'OCR...');
            if (dualFrontThumbEl) dualFrontThumbEl.src = cap.url;
            if (dualFrontImgEl) {
                dualFrontImgEl.src = cap.annotatedUrl || cap.url;
                dualFrontImgEl.classList.remove('hidden');
            }
            try { stopCamera(); } catch (e) { }

            var els1 = splitPanelEls('front', 1), els2 = splitPanelEls('front', 2);
            if (els1.mini.img) els1.mini.img.src = cap1.url;
            if (els1.res.img) els1.res.img.src = cap1.url;
            if (els1.mini.meta) els1.mini.meta.textContent = 'Label 1 · ' + slot1.w + ' × ' + slot1.h + ' px' + (slot1.is_fallback ? ' (Auto)' : ' (OpenCV)');

            if (els2.mini.img) els2.mini.img.src = cap2.url;
            if (els2.res.img) els2.res.img.src = cap2.url;
            if (els2.mini.meta) els2.mini.meta.textContent = 'Label 2 · ' + slot2.w + ' × ' + slot2.h + ' px' + (slot2.is_fallback ? ' (Auto)' : ' (OpenCV)');

            if (inDualReview) {
                if (dualFrontMiniEl) dualFrontMiniEl.classList.add('hidden');
                dualHideBackMini();
                if (dualResultCardEl) dualResultCardEl.classList.remove('hidden');
                dualUpdateResultMeta();
                if (dualProcessAllFeedbackEl) {
                    dualProcessAllFeedbackEl.textContent = 'Label Front terdeteksi! Memproses OCR Label 1 & 2...';
                    dualProcessAllFeedbackEl.className = 'text-xs font-semibold text-sky-600';
                }
            } else {
                dualUpdateFrontMini();
                splitSetAdjustVisible('front', false);
                splitSetTripleVisible('front', true);
                if (frontReviewImgEl) {
                    frontReviewImgEl.src = data.annotated_preview || cap.url;
                }
                dualSetStageInfo('front');
                dualShowMiniFeedback('Label terdeteksi! Memproses OCR Label 1 & 2...', false);
                if (dualNextToBackEl) dualNextToBackEl.disabled = true;
                if (dualResultCardEl) dualResultCardEl.classList.add('hidden');
                try { dualHideBackLoading(); } catch (e) { }
                dualHideBackMini();
            }
        } else {
            dualRevokeSide('back');
            lastCaptureBack = cap;
            pendingOcrBack = null;
            dualBackDone = false;
            dualSetBadge(dualBackBadgeEl, 'processing', 'OCR...');
            if (dualBackImgEl) {
                dualBackImgEl.src = cap.annotatedUrl || cap.url;
                dualBackImgEl.classList.remove('hidden');
            }
            try { stopCamera(); } catch (e) { }

            var bEls1 = splitPanelEls('back', 1), bEls2 = splitPanelEls('back', 2);
            if (bEls1.mini.img) bEls1.mini.img.src = cap1.url;
            if (bEls1.res.img) bEls1.res.img.src = cap1.url;
            if (bEls1.mini.meta) bEls1.mini.meta.textContent = 'Label 1 · ' + slot1.w + ' × ' + slot1.h + ' px' + (slot1.is_fallback ? ' (Auto)' : ' (OpenCV)');

            if (bEls2.mini.img) bEls2.mini.img.src = cap2.url;
            if (bEls2.res.img) bEls2.res.img.src = cap2.url;
            if (bEls2.mini.meta) bEls2.mini.meta.textContent = 'Label 2 · ' + slot2.w + ' × ' + slot2.h + ' px' + (slot2.is_fallback ? ' (Auto)' : ' (OpenCV)');

            if (inDualReview) {
                if (dualFrontMiniEl) dualFrontMiniEl.classList.add('hidden');
                dualHideBackMini();
                if (dualResultCardEl) dualResultCardEl.classList.remove('hidden');
                dualUpdateResultMeta();
                if (dualProcessAllFeedbackEl) {
                    dualProcessAllFeedbackEl.textContent = 'Label Back terdeteksi! Memproses OCR Label 1 & 2...';
                    dualProcessAllFeedbackEl.className = 'text-xs font-semibold text-sky-600';
                }
            } else {
                dualSetStageInfo('back');
                dualShowBackMini(cap);
                splitSetAdjustVisible('back', false);
                splitSetTripleVisible('back', true);
                if (backReviewImgEl) {
                    backReviewImgEl.src = cap.annotatedUrl || data.annotated_preview || cap.url;
                }
                dualShowBackMiniFeedback('Label terdeteksi! Memproses OCR Label 1 & 2...', false);
            }
        }

        // Jalankan OCR Label 1 dan Label 2 secara paralel
        var completedSlots = 0;
        function onSlotOcrFinished() {
            completedSlots++;
            if (completedSlots >= 2) {
                if (captureBtn) captureBtn.disabled = false;
                dualSetBusy(side, false);
                dualSetRotateUI(side, true);
                dualSetProcessUI(side, true);
                if (side === 'front') {
                    dualFrontDone = true;
                    dualSetBadge(dualFrontBadgeEl, 'success', 'selesai ✓');
                    dualShowMiniFeedback('FRONT selesai diproses!', false);
                } else {
                    dualBackDone = true;
                    dualSetBadge(dualBackBadgeEl, 'success', 'selesai ✓');
                    dualShowBackMiniFeedback('BACK selesai diproses!', false);
                }
                dualUpdateSaveState();
                dualUpdateProcessAllState();
                refScheduleDraftSave();
                dualFireSideDoneCallback(side);
            }
        }

        // Jalankan OCR Label 1 lalu Label 2 secara sekuensial (1 aktif pada satu waktu).
        sendSplitOcr(side, 1, function () {
            onSlotOcrFinished();
            if (!splitGetCap(side, 2)) {
                onSlotOcrFinished();
                return;
            }
            sendSplitOcr(side, 2, onSlotOcrFinished);
        });
    }

    function dualCaptureForSide(side) {
        if (!videoEl || !videoEl.videoWidth) {
            if (captureBtn) captureBtn.disabled = false;
            showCaptureFeedback('Kamera belum siap.', true);
            return;
        }

        var vw = videoEl.videoWidth;
        var vh = videoEl.videoHeight;
        var capCanvas = document.createElement('canvas');
        capCanvas.width = vw;
        capCanvas.height = vh;
        var ctx = capCanvas.getContext('2d');
        ctx.drawImage(videoEl, 0, 0, vw, vh);

        if (side === 'front') {
            dualBaseFront = capCanvas;
            dualDegFront = 0;
        } else {
            dualBaseBack = capCanvas;
            dualDegBack = 0;
        }
        dualUpdateDegLabels();

        capCanvas.toBlob(function (blob) {
            if (captureBtn) captureBtn.disabled = false;
            if (!blob) {
                if (side === 'front') dualBaseFront = null; else dualBaseBack = null;
                showCaptureFeedback('Capture gagal. Silakan coba lagi.', true);
                return;
            }
            dualEnsureBaseStamp();
            var now = new Date();
            var tId = (selectedTemplate && selectedTemplate.id) || 'AUTO';
            var tName = (selectedTemplate && selectedTemplate.name) || 'Auto-Detected';
            var cap = {
                blob: blob,
                url: URL.createObjectURL(blob),
                filename: dualBuildFilename(side),
                templateId: tId,
                templateName: tName,
                widthCm: 3.5,
                heightCm: 9.0,
                widthPx: vw,
                heightPx: vh,
                filesize: blob.size,
                capturedAt: now
            };

            if (side === 'front') {
                dualRevokeSide('front');
                lastCaptureFront = cap;
                pendingOcrFront = null;
                dualFrontDone = false;
                dualSetBadge(dualFrontBadgeEl, 'idle', 'idle');
                if (dualFrontThumbEl) dualFrontThumbEl.src = cap.url;
                flashEffect();

                // Bila Sisi Belakang SUDAH pernah difoto (mis. Retake Front dari layar review):
                // langsung kembali ke layar review agar operator tidak perlu memfoto ulang belakang.
                if (lastCaptureBack) {
                    try { stopCamera(); } catch (e) { }
                    if (dualFrontMiniEl) dualFrontMiniEl.classList.add('hidden');
                    dualEnterDualResult();
                    return;
                }

                // Sisi Depan pertama kali difoto: kamera TETAP AKTIF, langsung beralih ke Sisi Belakang (Back).
                dualSide = 'back';
                dualSetStageInfo('back');
                dualApplyStageToCamera();
                dualUpdateFrontMini();
                if (dualFrontOcrEl) dualFrontOcrEl.textContent = 'Sisi Depan tersimpan. Lanjut capture Sisi Belakang, lalu rotasi & proses di layar review.';
                dualShowMiniFeedback('Sisi Depan tersimpan ✓. Silakan balik pakaian lalu tekan "Capture Label 2".', false);
                if (captureBtn) captureBtn.disabled = false;
                showCaptureFeedback('Sisi Depan tersimpan ✓! Balik pakaian ke Sisi Belakang, lalu tekan Capture Label 2.', false);
                if (dualNextToBackEl) dualNextToBackEl.disabled = false;
                splitSetAdjustVisible('front', true);
                splitSetTripleVisible('front', false);
                if (dualResultCardEl) dualResultCardEl.classList.add('hidden');
                try { dualHideBackLoading(); } catch (e) { }
                dualHideBackMini();
            } else {
                dualRevokeSide('back');
                lastCaptureBack = cap;
                pendingOcrBack = null;
                dualBackDone = false;
                dualSetBadge(dualBackBadgeEl, 'idle', 'idle');
                flashEffect();

                // Sisi Belakang sudah di-capture -> kedua sisi lengkap!
                // Matikan kamera dan langsung buka Layar Review Tunggal (dual-result-card).
                try { stopCamera(); } catch (e) { }
                if (dualFrontMiniEl) dualFrontMiniEl.classList.add('hidden');
                try { dualHideBackLoading(); } catch (e) { }
                dualHideBackMini();
                dualEnterDualResult();
            }
            dualUpdateSaveState();
            refScheduleDraftSave();
        }, 'image/png');
    }

    function dualGetAbort(side) {
        if (side === 'front') {
            try { if (dualOcrAbortFront) dualOcrAbortFront.abort(); } catch (e) { }
            try { dualOcrAbortFront = (typeof AbortController !== 'undefined') ? new AbortController() : null; } catch (e) { dualOcrAbortFront = null; }
            return dualOcrAbortFront;
        }
        try { if (dualOcrAbortBack) dualOcrAbortBack.abort(); } catch (e) { }
        try { dualOcrAbortBack = (typeof AbortController !== 'undefined') ? new AbortController() : null; } catch (e) { dualOcrAbortBack = null; }
        return dualOcrAbortBack;
    }

    function triggerAutoOcrFor(side) {
        var cap = (side === 'front') ? lastCaptureFront : lastCaptureBack;
        if (!cap || !cap.blob) return;
        var token = '';
        try { token = sessionStorage.getItem('label_inspection_token') || localStorage.getItem('label_inspection_token') || ''; } catch (e) { }
        if (!token) { dualRenderOcrError(side, 'Sesi telah berakhir. Silakan login kembali.'); return; }
        var aborter = dualGetAbort(side);
        dualSetBadge(side === 'front' ? dualFrontBadgeEl : dualBackBadgeEl, 'processing', 'processing');
        if (side === 'front') { if (dualFrontTextEl) dualFrontTextEl.textContent = 'Memproses OCR...'; }
        else { if (dualBackTextEl) dualBackTextEl.textContent = 'Memproses OCR...'; }
        if (side === 'front' && dualFrontOcrEl) dualFrontOcrEl.textContent = 'Memproses OCR sisi depan...';
        dualUpdateSaveState();
        var fd = new FormData();
        fd.append('image', cap.blob, cap.filename);
        fd.append('template_id', cap.templateId);
        fd.append('template_name', cap.templateName);
        fd.append('template_width', cap.widthCm * 10);
        fd.append('template_height', cap.heightCm * 10);
        fd.append('filename', cap.filename);
        fd.append('resolution_w', cap.widthPx);
        fd.append('resolution_h', cap.heightPx);
        fd.append('filesize', cap.filesize);
        var fetchOpts = {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + token,
                'Accept': 'application/json'
            },
            body: fd
        };
        if (aborter && aborter.signal) fetchOpts.signal = aborter.signal;
        var capturedFilename = cap.filename;
        fetch('/api/ocr/preview', fetchOpts).then(function (res) {
            if (res.status === 401) { try { sessionStorage.removeItem('label_inspection_token'); } catch (e) { } throw new Error('UNAUTHORIZED'); }
            if (res.status === 429) return res.json().then(function (d) {
                var wait = (d && d.retry_after_seconds) || 60;
                throw new Error('RATE_LIMITED:' + wait);
            }, function () { throw new Error('RATE_LIMITED:60'); });
            var ct = res.headers.get('content-type') || '';
            if (!res.ok) {
                if (ct.indexOf('application/json') !== -1) {
                    return res.json().then(function (d) { throw new Error((d && d.message) || ('HTTP ' + res.status)); });
                }
                throw new Error('Server error (HTTP ' + res.status + ')');
            }
            if (ct.indexOf('application/json') === -1) {
                throw new Error('Respon server bukan format JSON yang valid');
            }
            return res.json();
        }).then(function (data) {
            var syncOcr = null;
            if (data && data.data && data.data.cleaned_text) syncOcr = data.data;
            else if (data && data.cleaned_text) syncOcr = data;
            if (syncOcr && syncOcr.cleaned_text) {
                var syncFn = syncOcr.original_filename || syncOcr.filename || capturedFilename;
                var expected = (side === 'front' ? (lastCaptureFront && lastCaptureFront.filename) : (lastCaptureBack && lastCaptureBack.filename));
                if (syncFn && expected && syncFn !== expected) return;
                dualRenderOcrResult(side, syncOcr);
                return;
            }
            if (data && (data.status === 'empty' || (data.data && (data.data.ocr_status === 'empty' || data.data.status === 'empty')))) {
                dualRenderOcrError(side, 'OCR kosong - gambar terlalu gelap atau kontras rendah. Coba Retake sisi ini dengan pencahayaan lebih terang.');
                return;
            }
            dualPollOcr(side, capturedFilename, 0);
        }).catch(function (err) {
            if (err && err.name === 'AbortError') return;
            if (err && err.message && err.message.indexOf('RATE_LIMITED') === 0) {
                var parts = String(err.message).split(':');
                var waitSecs = parseInt(parts[1], 10) || 60;
                dualRenderOcrError(side, 'Terlalu cepat - FastAPI batasi 5 gambar/menit. Tunggu ' + waitSecs + ' detik lalu Retake sisi ini.');
                return;
            }
            if (err && err.message === 'UNAUTHORIZED') dualRenderOcrError(side, 'Sesi berakhir. Silakan login kembali.');
            else dualRenderOcrError(side, (err && err.message) || 'Gagal memproses OCR sisi ini. Coba Retake.');
        });
    }

    function dualPollOcr(side, filename, attempt) {
        attempt = attempt || 0;
        var expected = (side === 'front' ? (lastCaptureFront && lastCaptureFront.filename) : (lastCaptureBack && lastCaptureBack.filename));
        if (expected && filename !== expected) return;
        if (attempt >= OCR_POLL_MAX_ATTEMPTS) {
            dualRenderOcrError(side, 'Masih processing setelah 120 detik. Klik Cek Lagi sisi ini (tanpa capture ulang).');
            return;
        }
        var token = '';
        try { token = sessionStorage.getItem('label_inspection_token'); } catch (e) { }
        if (!token) return;
        var jitter = Math.floor(Math.random() * 500);
        var delay = attempt === 0 ? 0 : OCR_POLL_INTERVAL_MS + jitter;
        setTimeout(function () {
            var expected2 = (side === 'front' ? (lastCaptureFront && lastCaptureFront.filename) : (lastCaptureBack && lastCaptureBack.filename));
            if (expected2 && filename !== expected2) return;
            fetch('/api/ocr/' + encodeURIComponent(filename) + '?_t=' + Date.now(), {
                headers: { 'Authorization': 'Bearer ' + token, 'Accept': 'application/json' }
            }).then(function (res) {
                if (res.status === 401) throw new Error('UNAUTHORIZED');
                if (res.status === 429) return res.json().then(function (d) {
                    throw new Error('RATE_LIMITED:' + ((d && d.retry_after_seconds) || 60));
                }, function () { throw new Error('RATE_LIMITED:60'); });
                if (res.status === 422) throw new Error('EMPTY');
                if (res.status === 202) return { status: 'processing' };
                if (res.status === 404) return { status: 'not_found' };
                if (!res.ok) throw new Error('poll failed');
                return res.json();
            }).then(function (data) {
                var payload = data && data.data ? data.data : data;
                if (payload && payload.cleaned_text) {
                    var pf = payload.original_filename || payload.filename || '';
                    if (pf && pf !== filename) { dualPollOcr(side, filename, attempt + 1); return; }
                    dualRenderOcrResult(side, payload);
                    return;
                }
                if (payload && payload.status === 'empty') {
                    dualRenderOcrError(side, 'OCR kosong - gambar terlalu gelap atau kontras rendah. Coba Retake sisi ini.');
                    return;
                }
                dualPollOcr(side, filename, attempt + 1);
            }).catch(function (err) {
                if (err && err.message === 'UNAUTHORIZED') { dualRenderOcrError(side, 'Sesi berakhir. Silakan login kembali.'); return; }
                if (err && err.message === 'EMPTY') { dualRenderOcrError(side, 'OCR kosong - coba Retake sisi ini.'); return; }
                if (err && err.message && err.message.indexOf('RATE_LIMITED') === 0) {
                    var w = parseInt(String(err.message).split(':')[1], 10) || 60;
                    dualRenderOcrError(side, 'Terlalu cepat - tunggu ' + w + ' detik lalu Retake sisi ini.');
                    return;
                }
                dualPollOcr(side, filename, attempt + 1);
            });
        }, delay);
    }

    // ===== Split OCR: 1 sisi -> Label 1 + Label 2, dikirim SEQUENTIAL (bukan paralel) =====
    // Alasan sequential: OCR eksternal serial 1 engine + rate-limit ketat; paralel memicu 429/timeout.
    function sendSplitOcr(side, idx, doneCb) {
        var cap = splitGetCap(side, idx);
        var els = splitPanelEls(side, idx);
        if (!cap || !cap.blob) {
            dualRenderSplitOcrError(side, idx, 'Capture belahan hilang. Tekan Simpan ulang sisi ini.');
            if (typeof doneCb === 'function') { try { doneCb(); } catch (e) { } }
            return;
        }
        var token = '';
        try { token = sessionStorage.getItem('label_inspection_token') || localStorage.getItem('label_inspection_token') || ''; } catch (e) { }
        if (!token) {
            dualRenderSplitOcrError(side, idx, 'Sesi telah berakhir. Silakan login kembali.');
            if (typeof doneCb === 'function') { try { doneCb(); } catch (e) { } }
            return;
        }
        var aborter = null;
        try { aborter = (typeof AbortController !== 'undefined') ? new AbortController() : null; } catch (e) { aborter = null; }
        splitSetAbort(side, idx, aborter);
        dualSetSplitBadge(els.mini.badge, 'processing', 'Label ' + idx + ' · processing');
        dualSetSplitBadge(els.res.badge, 'processing', 'Label ' + idx + ' · processing');
        if (els.mini.ocr) els.mini.ocr.textContent = 'Memproses OCR Label ' + idx + '...';
        if (els.res.text) els.res.text.textContent = 'Memproses OCR Label ' + idx + '...';
        splitSetCheck(side, idx, false);
        refreshSplitView(side);
        // Paritas Front: section 3 gambar Back tetap tampil selama OCR (jangan tutup dengan loader).
        // Loader hanya disembunyikan defensif (anti sisa dari alur lama / race).
        try { dualHideBackLoading(); } catch (e) { }
        var inReviewNow = (dualSide === 'done') || !!(dualResultCardEl && !dualResultCardEl.classList.contains('hidden'));
        if (side === 'back' && dualBackMiniEl && !inReviewNow) dualBackMiniEl.classList.remove('hidden');
        dualUpdateSaveState();
        var fd = new FormData();
        fd.append('image', cap.blob, cap.filename);
        fd.append('template_id', cap.templateId);
        fd.append('template_name', cap.templateName);
        fd.append('template_width', cap.widthCm * 10);
        fd.append('template_height', cap.heightCm * 10);
        fd.append('filename', cap.filename);
        fd.append('resolution_w', cap.widthPx);
        fd.append('resolution_h', cap.heightPx);
        fd.append('filesize', cap.filesize);
        var fetchOpts = {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + token,
                'Accept': 'application/json'
            },
            body: fd
        };
        if (aborter && aborter.signal) fetchOpts.signal = aborter.signal;
        var capturedFilename = cap.filename;
        fetch('/api/ocr/preview', fetchOpts).then(function (res) {
            if (res.status === 401) { try { sessionStorage.removeItem('label_inspection_token'); } catch (e) { } throw new Error('UNAUTHORIZED'); }
            if (res.status === 429) return res.json().then(function (d) {
                var wait = (d && d.retry_after_seconds) || 60;
                throw new Error('RATE_LIMITED:' + wait);
            }, function () { throw new Error('RATE_LIMITED:60'); });
            var ct = res.headers.get('content-type') || '';
            if (!res.ok) {
                if (ct.indexOf('application/json') !== -1) {
                    return res.json().then(function (d) {
                        var firstErr = (d && d.errors && typeof d.errors === 'object') ? Object.values(d.errors)[0] : null;
                        var errDetail = Array.isArray(firstErr) ? firstErr[0] : firstErr;
                        throw new Error(errDetail || (d && d.message) || ('HTTP ' + res.status));
                    });
                }
                throw new Error('Server error (HTTP ' + res.status + ')');
            }
            if (ct.indexOf('application/json') === -1) {
                throw new Error('Respon server bukan format JSON yang valid');
            }
            return res.json();
        }).then(function (data) {
            var syncOcr = null;
            if (data && data.data && data.data.cleaned_text) syncOcr = data.data;
            else if (data && data.cleaned_text) syncOcr = data;
            if (syncOcr && syncOcr.cleaned_text) {
                var syncFn = syncOcr.original_filename || syncOcr.filename || capturedFilename;
                var cur = splitGetCap(side, idx);
                if (!cur || (syncFn && syncFn !== cur.filename)) {
                    if (typeof doneCb === 'function') { try { doneCb(); } catch (e) { } }
                    return;
                }
                dualRenderSplitOcrResult(side, idx, syncOcr);
                if (typeof doneCb === 'function') { try { doneCb(); } catch (e) { } }
                return;
            }
            if (data && (data.status === 'empty' || (data.data && (data.data.ocr_status === 'empty' || data.data.status === 'empty')))) {
                dualRenderSplitOcrError(side, idx, 'OCR kosong Label ' + idx + ' - gambar terlalu gelap. Coba Retake sisi ini.');
                if (typeof doneCb === 'function') { try { doneCb(); } catch (e) { } }
                return;
            }
            dualPollSplitOcr(side, idx, capturedFilename, 0, doneCb);
        }).catch(function (err) {
            if (err && err.name === 'AbortError') return;
            if (err && err.message && err.message.indexOf('RATE_LIMITED') === 0) {
                var parts = String(err.message).split(':');
                var waitSecs = parseInt(parts[1], 10) || 60;
                dualRenderSplitOcrError(side, idx, 'Terlalu cepat Label ' + idx + ' - tunggu ' + waitSecs + ' detik lalu Proses ulang.');
            } else if (err && err.message === 'UNAUTHORIZED') {
                dualRenderSplitOcrError(side, idx, 'Sesi berakhir. Silakan login kembali.');
            } else {
                dualRenderSplitOcrError(side, idx, (err && err.message) || 'Gagal memproses OCR Label ' + idx + '.');
            }
            if (typeof doneCb === 'function') { try { doneCb(); } catch (e) { } }
        });
    }

    function dualPollSplitOcr(side, idx, filename, attempt, doneCb) {
        attempt = attempt || 0;
        var cur = splitGetCap(side, idx);
        if (!cur || filename !== cur.filename) return;
        if (attempt >= OCR_POLL_MAX_ATTEMPTS) {
            dualRenderSplitOcrError(side, idx, 'Masih processing Label ' + idx + ' setelah 120 detik. Klik Cek Lagi (tanpa kirim ulang).');
            if (typeof doneCb === 'function') { try { doneCb(); } catch (e) { } }
            return;
        }
        var token = '';
        try { token = sessionStorage.getItem('label_inspection_token'); } catch (e) { }
        if (!token) return;
        var jitter = Math.floor(Math.random() * 500);
        var delay = attempt === 0 ? 0 : OCR_POLL_INTERVAL_MS + jitter;
        setTimeout(function () {
            var cur2 = splitGetCap(side, idx);
            if (!cur2 || filename !== cur2.filename) return;
            fetch('/api/ocr/' + encodeURIComponent(filename) + '?_t=' + Date.now(), {
                headers: { 'Authorization': 'Bearer ' + token, 'Accept': 'application/json' }
            }).then(function (res) {
                if (res.status === 401) throw new Error('UNAUTHORIZED');
                if (res.status === 429) return res.json().then(function (d) {
                    throw new Error('RATE_LIMITED:' + ((d && d.retry_after_seconds) || 60));
                }, function () { throw new Error('RATE_LIMITED:60'); });
                if (res.status === 422) throw new Error('EMPTY');
                if (res.status === 202) return { status: 'processing' };
                if (res.status === 404) return { status: 'not_found' };
                if (!res.ok) throw new Error('poll failed');
                return res.json();
            }).then(function (data) {
                var payload = data && data.data ? data.data : data;
                if (payload && payload.cleaned_text) {
                    var pf = payload.original_filename || payload.filename || '';
                    if (pf && pf !== filename) { dualPollSplitOcr(side, idx, filename, attempt + 1, doneCb); return; }
                    dualRenderSplitOcrResult(side, idx, payload);
                    if (typeof doneCb === 'function') { try { doneCb(); } catch (e) { } }
                    return;
                }
                if (payload && payload.status === 'empty') {
                    dualRenderSplitOcrError(side, idx, 'OCR kosong Label ' + idx + '. Coba Retake sisi ini.');
                    if (typeof doneCb === 'function') { try { doneCb(); } catch (e) { } }
                    return;
                }
                dualPollSplitOcr(side, idx, filename, attempt + 1, doneCb);
            }).catch(function (err) {
                if (err && err.message === 'UNAUTHORIZED') {
                    dualRenderSplitOcrError(side, idx, 'Sesi berakhir. Silakan login kembali.');
                    if (typeof doneCb === 'function') { try { doneCb(); } catch (e) { } }
                    return;
                }
                if (err && err.message === 'EMPTY') {
                    dualRenderSplitOcrError(side, idx, 'OCR kosong Label ' + idx + '.');
                    if (typeof doneCb === 'function') { try { doneCb(); } catch (e) { } }
                    return;
                }
                if (err && err.message && err.message.indexOf('RATE_LIMITED') === 0) {
                    var w = parseInt(String(err.message).split(':')[1], 10) || 60;
                    dualRenderSplitOcrError(side, idx, 'Terlalu cepat Label ' + idx + ' - tunggu ' + w + ' detik.');
                    if (typeof doneCb === 'function') { try { doneCb(); } catch (e) { } }
                    return;
                }
                dualPollSplitOcr(side, idx, filename, attempt + 1, doneCb);
            });
        }, delay);
    }

    // Teks OCR dianggap kosong bila: string kosong (setelah trim) + tidak ada lines.
    // Kontrak backend (TestSignalController, "kontrak RapidOCR 2026-09-11"): cleaned_text
    // 'none' = success VALID (FastAPI tidak menemukan teks: text_present=False, 0 lines).
    // Terbukti dari log FastAPI: cleaned_text='none' + callback Laravel 200 + PULL 200 OK.
    // Maka frontend WAJIB menerima 'none' sebagai sukses (badge success, Next aktif),
    // bukan error "OCR kosong ... gambar terlalu gelap". Jangan tambah daftar
    // placeholder di sini tanpa mengubah kontrak backend yang sama.
    function splitIsEmptyText(cleaned, lines) {
        var t = String(cleaned || '').trim();
        if (t === '' && !(lines && lines.length)) return true;
        return false;
    }

    function isSplitBlankText(cleaned) {
        return String(cleaned || '').trim().toLowerCase() === 'none';
    }

    function formatSplitOcrDisplayText(cleaned) {
        if (isSplitBlankText(cleaned)) return 'Label Kosong (Valid — tidak ada teks)';
        return cleaned || '-';
    }

    function dualMarkSplitBlank(side, idx) {
        var cap = splitGetCap(side, idx);
        if (!cap) {
            dualShowSaveFeedback('Crop ' + side.toUpperCase() + ' Label ' + idx + ' belum tersedia — proses deteksi terlebih dahulu.', true);
            return;
        }
        var ac = splitGetAbort(side, idx);
        if (ac) { try { ac.abort(); } catch (e) { } splitSetAbort(side, idx, null); }
        var blankPayload = {
            original_filename: cap.filename,
            status: 'success',
            cleaned_text: 'none',
            raw_text: '',
            lines: [],
            engine: 'manual_blank',
            is_blank: true,
            empty_reason: 'blank_label_manual'
        };
        dualRenderSplitOcrResult(side, idx, blankPayload);
    }

    function dualRenderSplitOcrResult(side, idx, data) {
        if (!data) return;
        var inReviewSplit = (dualSide === 'done') || !!(dualResultCardEl && !dualResultCardEl.classList.contains('hidden'));
        // Pastikan loader mati + section Back tampil di semua status terminal (hanya di alur mini lama).
        if (side === 'back') {
            try { dualHideBackLoading(); } catch (e) { }
            if (dualBackMiniEl && !inReviewSplit) dualBackMiniEl.classList.remove('hidden');
        }
        var cap = splitGetCap(side, idx);
        if (!cap) return;
        var dataFilename = data.original_filename || data.filename || '';
        if (dataFilename && dataFilename !== cap.filename) return;
        var cleaned = data.cleaned_text || data.cleanedText || '';
        if (splitIsEmptyText(cleaned, data.lines)) {
            dualRenderSplitOcrError(side, idx, 'OCR kosong Label ' + idx + ' - gambar terlalu gelap. Coba Retake sisi ini.');
            return;
        }
        var isBlank = isSplitBlankText(cleaned) || !!data.is_blank;
        var displayTxt = formatSplitOcrDisplayText(cleaned);
        var badgeLabel = isBlank ? ('Label ' + idx + ' · Kosong (Valid)') : ('Label ' + idx + ' · ' + (data.status || 'success'));
        splitSetOcr(side, idx, data);
        splitSetDone(side, idx, true);
        splitSetAbort(side, idx, null);
        var els = splitPanelEls(side, idx);
        var boldLines = (!isBlank && Array.isArray(data.bold_lines)) ? data.bold_lines : null;
        var iconSummary = !isBlank ? (data.icon_summary || null) : null;
        if (els.mini.ocr) els.mini.ocr.textContent = displayTxt;
        if (els.res.text) {
            renderSplitOcrWithBold(els.res.text, displayTxt, boldLines);
            renderSplitIconStrip(els.res.text, iconSummary);
        }
        dualSetSplitBadge(els.mini.badge, 'success', badgeLabel);
        dualSetSplitBadge(els.res.badge, 'success', badgeLabel);
        // Penanda checklist: ekstraksi selesai dan tampil di box.
        splitSetCheck(side, idx, true);
        refreshSplitView(side);
        try { console.log('[OCR Split] ' + side + '-' + idx + ' cleaned_text:', cleaned); } catch (e) { }
        if (side === 'front' && doneFront1 && doneFront2) {
            dualSetBadge(dualFrontBadgeEl, 'success', 'success');
            if (!inReviewSplit) {
                dualShowMiniFeedback('Front siap (Label 1+2) - lanjut ke Capture 2.', false);
                dualSetStageInfo('front-ok');
                dualSetProcessUI('front', false);
            } else {
                dualSetStageInfo((doneBack1 && doneBack2) ? 'dual-ok' : 'dual-review');
                dualSetProcessUI('front', true);
            }
        }
        if (side === 'back' && doneBack1 && doneBack2) {
            dualSetBadge(dualBackBadgeEl, 'success', 'success');
            if (!inReviewSplit) {
                dualShowBackMiniFeedback('Back siap (Label 1+2) — tekan Next untuk lihat hasil 2 sisi.', false);
                dualSetStageInfo('back-ok');
                dualSetProcessUI('back', false);
            } else {
                dualSetStageInfo((doneFront1 && doneFront2) ? 'dual-ok' : 'dual-review');
                dualSetProcessUI('back', true);
            }
        }
        // Paritas Front: Back done TIDAK auto ke Result — tunggu klik Next (dualGoToResult).
        dualUpdateSaveState();
        refScheduleDraftSave();
    }

    function dualRenderSplitOcrError(side, idx, message) {
        var inReviewErr = (dualSide === 'done') || !!(dualResultCardEl && !dualResultCardEl.classList.contains('hidden'));
        // Pastikan loader mati + section Back tampil hanya jika sedang di alur mini lama.
        if (side === 'back') {
            try { dualHideBackLoading(); } catch (e) { }
            if (dualBackMiniEl && !inReviewErr) dualBackMiniEl.classList.remove('hidden');
        }
        splitSetDone(side, idx, false);
        splitSetAbort(side, idx, null);
        var els = splitPanelEls(side, idx);
        if (els.mini.ocr) els.mini.ocr.textContent = message;
        if (els.res.text) {
            els.res.text.textContent = message;
            renderSplitIconStrip(els.res.text, null);
        }
        dualSetSplitBadge(els.mini.badge, 'failed', 'Label ' + idx + ' · failed');
        dualSetSplitBadge(els.res.badge, 'failed', 'Label ' + idx + ' · failed');
        splitSetCheck(side, idx, false);
        refreshSplitView(side);
        if (side === 'front') {
            dualSetBadge(dualFrontBadgeEl, 'failed', 'failed');
            dualShowMiniFeedback('Front Label ' + idx + ': ' + message + ' - Proses ulang atau Retake.', true);
            dualSetStageInfo('front');
            if (dualNextToBackEl) dualNextToBackEl.disabled = true;
        } else {
            dualSetBadge(dualBackBadgeEl, 'failed', 'failed');
            dualShowSaveFeedback('Back Label ' + idx + ': ' + message + ' - Proses ulang atau Retake.', true);
            dualShowBackMiniFeedback('Back Label ' + idx + ': ' + message, true);
        }
        dualSetRotateUI(side, true);
        dualSetProcessUI(side, true);
        dualUpdateSaveState();
    }

    function dualRenderOcrResult(side, data) {
        if (!data) return;
        var inReviewOld = (dualSide === 'done') || !!(dualResultCardEl && !dualResultCardEl.classList.contains('hidden'));
        // Pastikan loader mati + section Back tampil di jalur lama juga (hanya bila bukan di Review 2 Sisi).
        if (side === 'back') {
            try { dualHideBackLoading(); } catch (e) { }
            if (dualBackMiniEl && !inReviewOld) dualBackMiniEl.classList.remove('hidden');
        }
        var dataFilename = data.original_filename || data.filename || '';
        var cap = (side === 'front') ? lastCaptureFront : lastCaptureBack;
        if (cap && dataFilename && dataFilename !== cap.filename) return;
        var cleaned = data.cleaned_text || data.cleanedText || '';
        if (splitIsEmptyText(cleaned, data.lines)) {
            dualRenderOcrError(side, 'OCR kosong - gambar terlalu gelap atau kontras rendah. Coba Retake sisi ini dengan pencahayaan lebih terang.');
            return;
        }
        if (side === 'front') {
            pendingOcrFront = data; dualFrontDone = true;
            if (dualFrontOcrEl) dualFrontOcrEl.textContent = cleaned || '-';
            if (dualFrontTextEl) dualFrontTextEl.textContent = cleaned || '-';
            dualSetBadge(dualFrontBadgeEl, 'success', data.status || 'success');
            dualShowMiniFeedback('Front siap - lanjut ke Capture 2.', false);
            if (!inReviewOld) {
                dualSetStageInfo('front-ok');
                if (dualFrontMiniEl) dualFrontMiniEl.classList.remove('hidden');
                dualUpdateFrontMini();
            }
            dualSetRotateUI('front', true);
            dualSetProcessUI('front', false);
        } else {
            pendingOcrBack = data; dualBackDone = true;
            if (dualBackTextEl) dualBackTextEl.textContent = cleaned || '-';
            if (dualBackOcrEl) dualBackOcrEl.textContent = cleaned || '-';
            dualSetBadge(dualBackBadgeEl, 'success', data.status || 'success');
            dualShowBackMiniFeedback('Back siap — tekan Next untuk lihat hasil 2 sisi.', false);
            dualSetStageInfo('back-ok');
            dualSetRotateUI('back', true);
            dualSetProcessUI('back', false);
        }
        // Paritas Front (jalur lama): Back done TIDAK auto ke Result — tunggu klik Next (dualGoToResult).
        dualUpdateSaveState();
    }

    function dualRenderOcrError(side, message) {
        if (side === 'front') {
            dualFrontDone = false;
            if (dualFrontOcrEl) dualFrontOcrEl.textContent = message;
            if (dualFrontTextEl) dualFrontTextEl.textContent = message;
            dualSetBadge(dualFrontBadgeEl, 'failed', 'failed');
            dualShowMiniFeedback(message + ' - koreksi rotasi lalu Proses ulang atau Retake.', true);
            dualSetStageInfo('front');
            if (dualNextToBackEl) dualNextToBackEl.disabled = true;
            dualSetRotateUI('front', true);
            dualSetProcessUI('front', true);
        } else {
            dualBackDone = false;
            try { dualHideBackLoading(); } catch (e) { }
            if (dualBackTextEl) dualBackTextEl.textContent = message;
            if (dualBackOcrEl) dualBackOcrEl.textContent = message;
            dualSetBadge(dualBackBadgeEl, 'failed', 'failed');
            dualShowSaveFeedback('Back: ' + message + ' - koreksi rotasi lalu Proses ulang atau Retake.', true);
            dualShowBackMiniFeedback(message + ' - koreksi rotasi lalu Proses ulang.', true);
            if (lastCaptureBack) { try { dualShowBackMini(lastCaptureBack); } catch (e) { } }
            dualSetRotateUI('back', true);
            dualSetProcessUI('back', true);
            if (dualFrontMiniEl) dualFrontMiniEl.classList.add('hidden');
            if (scanHeader) scanHeader.classList.add('hidden');
            if (dualResultCardEl) dualResultCardEl.classList.remove('hidden');
            if (dualFrontImgEl && lastCaptureFront) dualFrontImgEl.src = lastCaptureFront.url;
            if (dualBackImgEl && lastCaptureBack) dualBackImgEl.src = lastCaptureBack.url;
            if (dualFrontTextEl && pendingOcrFront) dualFrontTextEl.textContent = pendingOcrFront.cleaned_text || '-';
            if (typeof dualUpdateResultMeta === 'function') { try { dualUpdateResultMeta(); } catch (e) { } }
            dualSetStageInfo('back');
            dualSide = dualFrontDone ? 'done' : 'back';
            if (dualResultCardEl && dualResultCardEl.scrollIntoView) {
                try { dualResultCardEl.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (e) { }
            }
        }
        dualUpdateSaveState();
    }

    function dualGoToBack() {
        if (!lastCaptureFront) { dualShowMiniFeedback('Capture Front terlebih dahulu.', true); return; }
        dualSide = 'back';
        try { dualHideBackLoading(); } catch (e) { }
        try { dualHideBackMini(); } catch (e) { }
        if (dualFrontMiniEl) dualFrontMiniEl.classList.add('hidden');
        if (dualResultCardEl) dualResultCardEl.classList.add('hidden');
        dualSetStageInfo('back');
        dualApplyStageToCamera();
        try { startCamera(); } catch (e) { }
        if (lastCaptureBack && dualBackImgEl) dualBackImgEl.src = lastCaptureBack.url;
    }

    function dualGoToResult() {
        if (!lastCaptureFront || !lastCaptureBack) { dualShowBackMiniFeedback('Capture Sisi Depan dan Belakang dulu.', true); return; }
        dualEnterDualResult();
    }

    function dualEnterDualResult() {
        dualSide = 'done';
        try { stopCamera(); } catch (e) { }
        try { dualHideBackLoading(); } catch (e) { }
        try { dualHideBackMini(); } catch (e) { }
        if (dualFrontMiniEl) dualFrontMiniEl.classList.add('hidden');
        if (resultCard) resultCard.classList.add('hidden');
        if (scanHeader) scanHeader.classList.add('hidden');
        if (dualResultCardEl) dualResultCardEl.classList.remove('hidden');

        // Pastikan kedua gambar full capture tampil di layar review
        if (dualFrontImgEl && lastCaptureFront) {
            dualFrontImgEl.src = lastCaptureFront.annotatedUrl || lastCaptureFront.url;
            dualFrontImgEl.classList.remove('hidden');
        }
        if (dualBackImgEl && lastCaptureBack) {
            dualBackImgEl.src = lastCaptureBack.annotatedUrl || lastCaptureBack.url;
            dualBackImgEl.classList.remove('hidden');
        }

        if (dualFrontTextEl && pendingOcrFront) dualFrontTextEl.textContent = pendingOcrFront.cleaned_text || '-';
        if (dualBackTextEl && pendingOcrBack) dualBackTextEl.textContent = pendingOcrBack.cleaned_text || '-';

        // Panel split hasil: 2 belahan per sisi + teks OCR per belahan.
        [['front', 1], ['front', 2], ['back', 1], ['back', 2]].forEach(function (pair) {
            var side = pair[0], idx = pair[1];
            var cap = splitGetCap(side, idx);
            var ocr = splitGetOcr(side, idx);
            var els = splitPanelEls(side, idx);
            if (cap && els.res.img) els.res.img.src = cap.url;
            if (els.res.text) {
                var resTxt = ocr ? formatSplitOcrDisplayText(ocr.cleaned_text || ocr.cleanedText) : '-';
                var resBold = (ocr && !isSplitBlankText(ocr.cleaned_text || ocr.cleanedText) && Array.isArray(ocr.bold_lines)) ? ocr.bold_lines : null;
                var resIcon = (ocr && !isSplitBlankText(ocr.cleaned_text || ocr.cleanedText)) ? (ocr.icon_summary || null) : null;
                renderSplitOcrWithBold(els.res.text, resTxt, resBold);
                renderSplitIconStrip(els.res.text, resIcon);
            }
            var done = splitGetDone(side, idx);
            var isBlk = ocr && (isSplitBlankText(ocr.cleaned_text || ocr.cleanedText) || !!ocr.is_blank);
            dualSetSplitBadge(els.res.badge, done ? 'success' : 'idle',
                done ? (isBlk ? ('Label ' + idx + ' · Kosong (Valid)') : ('Label ' + idx + ' · ' + (ocr && ocr.status ? ocr.status : 'success'))) : ('Label ' + idx + ' · idle'));
        });

        dualUpdateResultMeta();
        dualSetStageInfo('dual-review');
        dualSyncResultImages();
        dualSetRotateUI('front', true);
        dualSetRotateUI('back', true);
        dualSetProcessUI('front', true);
        dualSetProcessUI('back', true);
        dualUpdateSaveState();
        dualUpdateProcessAllState();
        if (dualResultCardEl && dualResultCardEl.scrollIntoView) {
            try { dualResultCardEl.scrollIntoView({ behavior: 'smooth', block: 'start' }); } catch (e) { }
        }
    }

    function dualRetake(side) {
        try { dualHideBackLoading(); } catch (e) { }
        var oldFn = (side === 'front' ? (lastCaptureFront && lastCaptureFront.filename) : (lastCaptureBack && lastCaptureBack.filename)) || '';
        try {
            if (side === 'front' && dualOcrAbortFront) dualOcrAbortFront.abort();
            if (side === 'back' && dualOcrAbortBack) dualOcrAbortBack.abort();
        } catch (e) { }
        if (side === 'front') dualOcrAbortFront = null; else dualOcrAbortBack = null;
        if (oldFn) {
            var token = '';
            try { token = sessionStorage.getItem('label_inspection_token'); } catch (e) { }
            if (token) {
                fetch('/api/ocr/retake-cleanup', {
                    method: 'POST',
                    headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ filename: oldFn })
                }).then(function (r) { return r.json(); })
                    .catch(function (e) { });
            }
        }
        splitAbortAll(side);
        dualSideDoneCallbacks[side] = null;
        dualCleanupSplitFiles(side);
        dualSplitRev[side] = (dualSplitRev[side] || 0) + 1;
        splitRevokeSide(side);
        splitResetPanels(side);
        dualSyncSplitAggregates();
        if (side === 'front') {
            dualRevokeSide('front');
            dualBaseFront = null; dualDegFront = 0; dualBusyFront = false;
            pendingOcrFront = null; dualFrontDone = false;
            dualSetBadge(dualFrontBadgeEl, 'idle', 'idle');
            if (dualFrontOcrEl) dualFrontOcrEl.textContent = 'Menunggu OCR...';
            if (dualFrontTextEl) dualFrontTextEl.textContent = '-';
            refFront1 = null; refFront2 = null;
            dualSide = 'front';
            if (dualResultCardEl) dualResultCardEl.classList.add('hidden');
            dualSetStageInfo('front');
            dualShowMiniFeedback('', false);
            dualUpdateDegLabels();
            dualSetRotateUI('front', false);
            dualSetProcessUI('front', false);
        } else {
            dualRevokeSide('back');
            dualBaseBack = null; dualDegBack = 0; dualBusyBack = false;
            pendingOcrBack = null; dualBackDone = false;
            dualSetBadge(dualBackBadgeEl, 'idle', 'idle');
            if (dualBackTextEl) dualBackTextEl.textContent = '-';
            if (dualBackOcrEl) dualBackOcrEl.textContent = 'Menunggu OCR...';
            refBack1 = null; refBack2 = null;
            dualShowBackMiniFeedback('', false);
            dualHideBackMini();
            dualSide = dualFrontDone ? 'back' : 'front';
            if (dualResultCardEl) dualResultCardEl.classList.add('hidden');
            if (dualFrontDone && dualSide === 'back') {
                if (dualFrontMiniEl) dualFrontMiniEl.classList.add('hidden');
                dualSetStageInfo('back');
            } else {
                dualSetStageInfo('front');
            }
            dualShowSaveFeedback('', false);
        }
        dualApplyStageToCamera();
        dualUpdateSaveState();
        refScheduleDraftSave();
        try { startCamera(); } catch (e) { }
    }

    function dualAppendOcr(fd, ocr) {
        if (!ocr) return;
        if (ocr.cleaned_text) fd.append('cleaned_text', ocr.cleaned_text);
        if (ocr.raw_text) fd.append('raw_text', ocr.raw_text);
        if (ocr.lines) fd.append('lines', JSON.stringify(ocr.lines));
        if (Array.isArray(ocr.bold_lines)) fd.append('bold_lines', JSON.stringify(ocr.bold_lines));
        if (ocr.icon_summary && typeof ocr.icon_summary === 'object') fd.append('icon_summary', JSON.stringify(ocr.icon_summary));
        if (ocr.engine) fd.append('engine', ocr.engine);
        if (ocr.language) fd.append('language', ocr.language);
        if (ocr.ocr_filename || ocr.filename) fd.append('ocr_filename', ocr.ocr_filename || ocr.filename);
        if (ocr.processing_time_seconds) fd.append('processing_time_seconds', String(ocr.processing_time_seconds));
        if (ocr.processed_at) fd.append('processed_at', String(ocr.processed_at));
    }

    function dualPostOne(cap, ocr, token, refName, sheetNo, sheetCount, setKey) {
        var fd = new FormData();
        fd.append('image', cap.blob, cap.filename);
        if (sheetNo) fd.append('sheet_no', String(sheetNo));
        if (sheetCount) fd.append('sheet_count', String(sheetCount));
        if (setKey) fd.append('template_set_key', String(setKey));
        fd.append('template_id', cap.templateId);
        fd.append('template_name', cap.templateName);
        // Nama custom popup (1 sesi front+back memakai nama yang sama).
        // Dikirim dalam request yang sama (tanpa RTT tambahan); server fallback
        // ke template_name bila kosong agar klien lama tetap kompatibel.
        if (refName && String(refName).trim() !== '') {
            fd.append('name', String(refName).trim().slice(0, REFNAME_MAX_LEN));
        }
        fd.append('template_width', cap.widthCm * 10);
        fd.append('template_height', cap.heightCm * 10);
        fd.append('filename', cap.filename);
        fd.append('resolution_w', cap.widthPx);
        fd.append('resolution_h', cap.heightPx);
        fd.append('filesize', cap.filesize);
        dualAppendOcr(fd, ocr);
        return fetch('/api/references', {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + token,
                'Accept': 'application/json'
            },
            body: fd
        })
            .then(function (res) {
                if (res.status === 401) throw new Error('UNAUTHORIZED');
                var ct = res.headers.get('content-type') || '';
                if (!res.ok) {
                    if (ct.indexOf('application/json') !== -1) {
                        return res.json().then(function (d) { throw new Error((d && d.message) || ('HTTP ' + res.status)); });
                    }
                    throw new Error('Server error (HTTP ' + res.status + ')');
                }
                if (ct.indexOf('application/json') === -1) {
                    throw new Error('Respon server bukan format JSON yang valid');
                }
                return res.json();
            });
    }

    function dualSetSaving(busy, text) {
        if (dualSaveBtnEl) dualSaveBtnEl.disabled = busy;
        if (dualRetakeFrontEl) dualRetakeFrontEl.disabled = busy;
        if (dualRetakeFront2El) dualRetakeFront2El.disabled = busy;
        if (dualRetakeBack2El) dualRetakeBack2El.disabled = busy;
        if (dualRetakeBackEl) dualRetakeBackEl.disabled = busy;
        if (dualNextToBackEl) dualNextToBackEl.disabled = busy;
        if (typeof dualNextToResultEl !== 'undefined' && dualNextToResultEl) dualNextToResultEl.disabled = busy;
        if (busy && dualSaveBtnTextEl) dualSaveBtnTextEl.textContent = text || 'Menyimpan...';
        else if (dualSaveBtnTextEl) dualSaveBtnTextEl.textContent = dualSheetCount > 1 ? ('Simpan Set (' + dualSheetCount + ' Lembar)') : 'Simpan 4 Label';
    }

    // Simpan final: 4 belahan berurutan Front-1 -> Front-2 -> Back-1 -> Back-2 (1 POST per belahan).
    function dualSaveBoth(refName) {
        dualSaveActiveSheetSnapshot(dualCurrentSheet);
        if (!dualAreAllSheetsReady()) {
            dualShowSaveFeedback('Lengkapi semua ' + dualSheetCount + ' lembar (4 label + OCR selesai tiap lembar) dulu.', true);
            return;
        }
        var sessionName = (refName !== undefined && refName !== null) ? String(refName).trim() : '';
        if (!sessionName && refnameInput) { sessionName = String(refnameInput.value || '').trim(); }
        if (!sessionName && pendingRefName) { sessionName = String(pendingRefName).trim(); }
        if (sessionName.length < REFNAME_MIN_LEN || sessionName.length > REFNAME_MAX_LEN) {
            dualShowSaveFeedback('Nama reference harus ' + REFNAME_MIN_LEN + '..' + REFNAME_MAX_LEN + ' karakter.', true);
            openRefnameModal();
            return;
        }
        var token = '';
        try { token = sessionStorage.getItem('label_inspection_token'); } catch (e) { }
        if (!token) { dualShowSaveFeedback('Sesi telah berakhir. Silakan login kembali.', true); return; }

        var effectiveSetKey = dualSheetCount > 1 ? dualEnsureSetKey() : null;
        var queue = [];
        for (var s = 1; s <= dualSheetCount; s++) {
            (function (sheetNo) {
                var snap = dualSheets[sheetNo];
                [
                    { key: 'front1', capKey: 'splitFrontA', ocrKey: 'ocrFront1', refKey: 'refFront1', label: 'Front Label 1' },
                    { key: 'front2', capKey: 'splitFrontB', ocrKey: 'ocrFront2', refKey: 'refFront2', label: 'Front Label 2' },
                    { key: 'back1', capKey: 'splitBackA', ocrKey: 'ocrBack1', refKey: 'refBack1', label: 'Back Label 1' },
                    { key: 'back2', capKey: 'splitBackB', ocrKey: 'ocrBack2', refKey: 'refBack2', label: 'Back Label 2' }
                ].forEach(function (spec) {
                    queue.push({
                        sheetNo: sheetNo,
                        key: 's' + sheetNo + '_' + spec.key,
                        shortKey: spec.key,
                        cap: snap[spec.capKey],
                        ocr: snap[spec.ocrKey],
                        getRef: function () { return snap[spec.refKey]; },
                        setRef: function (id) {
                            snap[spec.refKey] = id;
                            if (sheetNo === dualCurrentSheet) {
                                if (spec.refKey === 'refFront1') refFront1 = id;
                                else if (spec.refKey === 'refFront2') refFront2 = id;
                                else if (spec.refKey === 'refBack1') refBack1 = id;
                                else if (spec.refKey === 'refBack2') refBack2 = id;
                            }
                        },
                        label: (dualSheetCount > 1 ? ('Lembar ' + sheetNo + ' · ') : '') + spec.label
                    });
                });
            })(s);
        }

        var totalItems = queue.length;
        dualSetSaving(true, 'Menyimpan 1/' + totalItems + '...');
        dualShowSaveFeedback('Menyimpan 1/' + totalItems + ' (' + queue[0].label + ') sebagai "' + sessionName + '"...', false);
        showLoading('Menyimpan 1/' + totalItems + ' (' + queue[0].label + ')...');
        dualSetStageInfo('saving');

        var chain = Promise.resolve();
        var savedIds = {};
        var allIds = [];
        queue.forEach(function (item, i) {
            chain = chain.then(function () {
                var existing = item.getRef();
                if (existing) {
                    savedIds[item.key] = existing;
                    allIds.push(existing);
                    return null;
                }
                if (loadingText) loadingText.textContent = 'Menyimpan ' + (i + 1) + '/' + totalItems + ' (' + item.label + ')...';
                if (dualSaveBtnTextEl) dualSaveBtnTextEl.textContent = 'Menyimpan ' + (i + 1) + '/' + totalItems + '...';
                dualShowSaveFeedback('Menyimpan ' + (i + 1) + '/' + totalItems + ' (' + item.label + ')...', false);
                return dualPostOne(item.cap, item.ocr, token, sessionName, item.sheetNo, dualSheetCount, effectiveSetKey).then(function (res) {
                    var id = res && res.data && res.data.id ? res.data.id : null;
                    item.setRef(id);
                    savedIds[item.key] = id;
                    if (id) allIds.push(id);
                });
            });
        });
        chain.then(function () {
            if (loadingText) loadingText.textContent = 'Mengaktifkan acuan...';
            if (dualSaveBtnTextEl) dualSaveBtnTextEl.textContent = 'Mengaktifkan...';
            dualShowSaveFeedback('Mengaktifkan acuan...', false);
            var actPromise = effectiveSetKey
                ? fetch('/api/references/activate', {
                    method: 'POST',
                    headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ template_set_key: effectiveSetKey })
                }).then(function (r) { return r.json(); })
                : activateReferences(allIds, token);
            return actPromise.then(function () { return savedIds; }, function (actErr) {
                try { console.warn('[REF] dual activate safety-net gagal, lanjut (server sudah auto-activate)', actErr); } catch (e) { }
                return savedIds;
            });
        }).then(function (out) {
            hideLoading();
            dualSetSaving(false);
            var s1f1 = out.s1_front1 || allIds[0];
            var s1b1 = out.s1_back1 || allIds[2] || s1f1;
            try { sessionStorage.setItem('last_reference_id', String(s1f1 || '')); } catch (e) { }
            try { sessionStorage.setItem('last_reference_id_back', String(s1b1 || '')); } catch (e) { }
            try { sessionStorage.setItem('last_reference_id_front2', String(out.s1_front2 || '')); } catch (e) { }
            try { sessionStorage.setItem('last_reference_id_back2', String(out.s1_back2 || '')); } catch (e) { }
            try { sessionStorage.setItem('last_reference_set_key', String(effectiveSetKey || '')); } catch (e) { }
            try { sessionStorage.setItem('dual_base_stamp', String(dualBaseStamp || '')); } catch (e) { }
            try { refClearSavedDraft(); } catch (e) { }
            if (successTitleEl) successTitleEl.textContent = totalItems + ' Label Tersimpan';
            if (successDescEl) {
                successDescEl.textContent = dualSheetCount > 1
                    ? (dualSheetCount + ' lembar (' + totalItems + ' label) tersimpan sebagai 1 set Reference.')
                    : 'Front (Label 1+2) + Back (Label 1+2) tersimpan sebagai 1 set Reference.';
            }
            showSuccess();
            var target = '/check?ref=' + encodeURIComponent(s1f1) + '&ref_back=' + encodeURIComponent(s1b1);
            if (effectiveSetKey) target += '&set=' + encodeURIComponent(effectiveSetKey);
            try { window.__refGoCheck = target; } catch (e) { }
            if (backToScanBtn) {
                backToScanBtn.disabled = false;
                backToScanBtn.innerHTML = 'Continue ke Check Label' +
                    ' <svg class="w-4 h-4 inline" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">' +
                    '<path stroke-linecap="round" stroke-linejoin="round" d="M17 8l4 4m0 0l-4 4m4-4H3"/></svg>';
            }
            dualShowSaveFeedback(totalItems + ' label tersimpan - lanjut ke Check Label.', false);
            setTimeout(function () { window.location.href = target; }, 2500);
        }).catch(function (err) {
            hideLoading();
            dualSetSaving(false);
            dualSetStageInfo('dual-ok');
            if (err && err.message === 'UNAUTHORIZED') {
                try { sessionStorage.removeItem('label_inspection_token'); } catch (e) { }
                dualShowSaveFeedback('Sesi telah berakhir. Silakan login kembali.', true);
                return;
            }
            dualShowSaveFeedback('Gagal menyimpan (' + (err.message || 'error') + '). Belahan yang sudah tersimpan tidak diulang — tekan Simpan lagi.', true);
            dualUpdateSaveState();
        });
    }

    function getChooseToken() {
        try { return sessionStorage.getItem('label_inspection_token') || ''; } catch (e) { return ''; }
    }

    function stopChoosePolling() {
        if (choosePollTimer) {
            clearTimeout(choosePollTimer);
            choosePollTimer = null;
        }
        choosePollAttempts = 0;
    }

    function startChoosePolling() {
        if (choosePollTimer) return;
        if (choosePollAttempts >= CHOOSE_POLL_MAX_ATTEMPTS) {
            return;
        }
        choosePollTimer = setTimeout(function () {
            choosePollTimer = null;
            choosePollAttempts++;
            fetchChooseList(true, true);
        }, CHOOSE_POLL_INTERVAL_MS);
    }

    function refreshChooseList() {
        stopChoosePolling();
        if (chooseRefreshIcon) chooseRefreshIcon.classList.add('animate-spin');
        return Promise.resolve(fetchChooseList(false, true)).finally(function () {
            if (chooseRefreshIcon) {
                setTimeout(function () { chooseRefreshIcon.classList.remove('animate-spin'); }, 400);
            }
        });
    }

    function hideChoosePanel() {
        stopChoosePolling();
        abortChooseFetch();
        if (choosePanel) choosePanel.classList.add('hidden');
    }

    function revokeChooseBlobs() {
        chooseBlobUrls.forEach(function (u) { try { URL.revokeObjectURL(u); } catch (e) { } });
        chooseBlobUrls = [];
        chooseImageCache = {};
        chooseImagePromises = {};
    }

    function abortChooseFetch() {
        if (chooseAbort) { try { chooseAbort.abort(); } catch (e) { } chooseAbort = null; }
    }

    function openChoosePanel() {
        if (typeof stopCamera === 'function') { try { stopCamera(); } catch (e) { } }
        if (menuStep) menuStep.classList.add('hidden');
        if (templateStep) templateStep.classList.add('hidden');
        if (scanStep) scanStep.classList.add('hidden');
        if (window.ManualReferenceUI && typeof window.ManualReferenceUI.hide === 'function') {
            window.ManualReferenceUI.hide();
        }
        if (choosePanel) choosePanel.classList.remove('hidden');
        if (stepIndicator) stepIndicator.textContent = 'Pilih Reference';
        stopChoosePolling();
        fetchChooseList(false, true);
    }

    function setChooseLoading(on) {
        if (chooseLoading) chooseLoading.classList.toggle('hidden', !on);
        if (on && chooseError) chooseError.classList.add('hidden');
    }

    function showChooseError(msg) {
        if (!chooseError) return;
        chooseError.textContent = msg;
        chooseError.classList.remove('hidden');
    }

    function updateChoosePager() {
        if (choosePageInfo) {
            if (chooseTotal > 0) {
                choosePageInfo.textContent = chooseTotalPages > 1
                    ? ('Hal ' + choosePage + ' / ' + chooseTotalPages + ' · ' + chooseSets.length + ' set')
                    : (chooseSets.length + ' set tersimpan');
            } else {
                choosePageInfo.textContent = '-';
            }
        }
        if (choosePrev) choosePrev.disabled = choosePage <= 1;
        if (chooseNext) chooseNext.disabled = choosePage >= chooseTotalPages;
    }

    function escChooseHtml(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function chooseRowOcrStatus(ref) {
        if (!ref) return 'missing';
        var o = ref.ocr_result || ref.ocrResult || {};
        return o.status || 'unknown';
    }

    // ===== C3: Grouping Multi-Lembar Utuh (1 Set Template = 1 Entri Master-Detail) =====
    // Mengelompokkan baris dari /api/references berdasarkan template_set_key (prioritas 1),
    // session_key / basis filename (prioritas 2), atau baris tunggal lama (prioritas 3).
    function groupReferencesBySet(rows) {
        var map = {};
        var order = [];

        (rows || []).forEach(function (r) {
            if (!r) return;
            var fn = String(r.filename || '');
            var setKey = r.template_set_key ? String(r.template_set_key).trim() : '';
            var sessKey = r.session_key ? String(r.session_key).trim() : '';
            var m = fn.match(/^(.*)-(front|back)(-\d+)?(\.[a-z0-9]+)?$/i);
            var side = m ? m[2].toLowerCase() : String(r.side || 'single').toLowerCase();
            var idx = (m && m[3]) ? parseInt(m[3].slice(1), 10) : 1;
            if (idx !== 2) idx = 1;
            var sheetNo = Math.max(1, parseInt(r.sheet_no, 10) || 1);
            var sheetCount = Math.max(sheetNo, parseInt(r.sheet_count, 10) || 1);

            var groupKey = '';
            var isLegacySingle = false;
            if (setKey) {
                groupKey = 'tset:' + setKey;
            } else if (m || sessKey) {
                groupKey = 'sess:' + (sessKey || m[1]);
            } else {
                groupKey = 'row:' + String(r.id);
                isLegacySingle = true;
            }

            if (!map[groupKey]) {
                map[groupKey] = {
                    key: groupKey,
                    templateSetKey: setKey || null,
                    sessionKey: sessKey || (m ? m[1] : '') || null,
                    sheetCount: sheetCount,
                    templateId: r.template_id || '',
                    templateName: r.template_name || '',
                    rawName: (r.name && String(r.name).trim() !== '') ? String(r.name).trim() : '',
                    matchKeywords: (r.match_keywords && String(r.match_keywords).trim() !== '') ? String(r.match_keywords).trim() : '',
                    createdByName: (r.created_by_name || (r.user && r.user.name) || ''),
                    createdByNik: (r.created_by_nik || (r.user && r.user.nik) || ''),
                    createdAt: r.created_at || r.updated_at || '',
                    singleLegacy: isLegacySingle,
                    allRows: [],
                    sheets: {}
                };
                order.push(groupKey);
            }

            var grp = map[groupKey];
            grp.sheetCount = Math.max(grp.sheetCount, sheetCount, sheetNo);
            if (!grp.templateSetKey && setKey) grp.templateSetKey = setKey;
            if (!grp.sessionKey && sessKey) grp.sessionKey = sessKey;
            if (!grp.rawName && r.name && String(r.name).trim() !== '') grp.rawName = String(r.name).trim();
            if (!grp.matchKeywords && r.match_keywords && String(r.match_keywords).trim() !== '') grp.matchKeywords = String(r.match_keywords).trim();
            if (!grp.templateId && r.template_id) grp.templateId = r.template_id;
            if (!grp.templateName && r.template_name) grp.templateName = r.template_name;
            if (!grp.createdByName) grp.createdByName = r.created_by_name || (r.user && r.user.name) || '';
            if (!grp.createdByNik) grp.createdByNik = r.created_by_nik || (r.user && r.user.nik) || '';
            if (grp.singleLegacy && (sheetCount > 1 || m || sessKey)) grp.singleLegacy = false;
            grp.allRows.push(r);

            if (!grp.sheets[sheetNo]) {
                grp.sheets[sheetNo] = {
                    sheetNo: sheetNo,
                    sessionKey: sessKey || '',
                    front1: null,
                    front2: null,
                    back1: null,
                    back2: null,
                    rows: []
                };
            }
            var sh = grp.sheets[sheetNo];
            sh.rows.push(r);
            if (!sh.sessionKey && sessKey) sh.sessionKey = sessKey;

            if (side === 'front' || side === 'single') {
                if (idx === 2 && !sh.front2) sh.front2 = r;
                else if (idx === 1 && !sh.front1) sh.front1 = r;
                else if (!sh.front1) sh.front1 = r;
                else if (!sh.front2) sh.front2 = r;
            } else if (side === 'back') {
                if (idx === 2 && !sh.back2) sh.back2 = r;
                else if (idx === 1 && !sh.back1) sh.back1 = r;
                else if (!sh.back1) sh.back1 = r;
                else if (!sh.back2) sh.back2 = r;
            }
        });

        return order.map(function (k) {
            var g = map[k];
            var hasFourSplitAnywhere = g.sheetCount > 1 || g.allRows.some(function (r) {
                return /-(front|back)-2(\.[a-z0-9]+)?$/i.test(String(r.filename || ''));
            });
            var isTrueSingleFile = g.singleLegacy && g.sheetCount === 1 && g.allRows.length === 1;
            var expectedPerSheet = isTrueSingleFile ? 1 : (hasFourSplitAnywhere ? 4 : 2);
            g.expectedPerSheet = expectedPerSheet;

            // Tentukan tanggal paling awal di set (saat mulai dibuat)
            try {
                var times = g.allRows
                    .map(function (r) { return r.created_at || r.updated_at || ''; })
                    .filter(Boolean)
                    .map(function (ts) { return { raw: ts, ms: new Date(ts).getTime() }; })
                    .filter(function (o) { return !isNaN(o.ms); });
                if (times.length) {
                    times.sort(function (a, b) { return a.ms - b.ms; });
                    g.createdAt = times[0].raw;
                }
            } catch (e) { }

            g.title = g.rawName || g.templateName || (g.allRows[0] && g.allRows[0].filename) || ('Reference #' + (g.allRows[0] ? g.allRows[0].id : '-'));

            // Evaluasi kelengkapan & status OCR per lembar 1..sheetCount
            var completedSheets = 0;
            var missingReasons = [];
            for (var s = 1; s <= g.sheetCount; s++) {
                if (!g.sheets[s]) {
                    g.sheets[s] = { sheetNo: s, sessionKey: '', front1: null, front2: null, back1: null, back2: null, rows: [] };
                }
                var sh = g.sheets[s];
                var okSheet = false;
                if (expectedPerSheet === 1) {
                    okSheet = !!(sh.front1 || sh.rows[0]);
                    if (!okSheet) missingReasons.push('Lembar ' + s + ': foto acuan belum ada');
                } else if (expectedPerSheet === 2) {
                    okSheet = !!(sh.front1 && sh.back1);
                    if (!sh.front1) missingReasons.push('Lembar ' + s + ': sisi Depan belum ada');
                    if (!sh.back1) missingReasons.push('Lembar ' + s + ': sisi Belakang belum ada');
                } else {
                    okSheet = !!(sh.front1 && sh.front2 && sh.back1 && sh.back2);
                    var miss = [];
                    if (!sh.front1 || !sh.front2) miss.push('Depan ' + [!sh.front1 ? '1' : '', !sh.front2 ? '2' : ''].filter(Boolean).join('&'));
                    if (!sh.back1 || !sh.back2) miss.push('Belakang ' + [!sh.back1 ? '1' : '', !sh.back2 ? '2' : ''].filter(Boolean).join('&'));
                    if (miss.length) missingReasons.push('Lembar ' + s + ': ' + miss.join(', ') + ' kosong');
                }
                sh.isComplete = okSheet;
                sh.hasFailedOcr = sh.rows.some(function (r) { return chooseRowOcrStatus(r) === 'failed'; });
                sh.hasPendingOcr = sh.rows.some(function (r) {
                    var st = chooseRowOcrStatus(r);
                    return st !== 'success' && st !== 'failed';
                });
                if (okSheet) completedSheets++;
            }

            g.completedSheets = completedSheets;
            g.isComplete = completedSheets >= g.sheetCount && missingReasons.length === 0;
            g.missingReasons = missingReasons;
            g.hasFailedOcr = g.allRows.some(function (r) { return chooseRowOcrStatus(r) === 'failed'; });
            g.hasPendingOcr = g.allRows.some(function (r) {
                var st = chooseRowOcrStatus(r);
                return st !== 'success' && st !== 'failed';
            });
            g.isActive = g.allRows.length > 0 && g.allRows.every(function (r) { return !!r.active; });
            g.inPool = g.allRows.length > 0 && g.allRows.every(function (r) { return !!(r.in_pool || r.active); });
            g.hasEditedOcr = g.allRows.some(function (r) {
                var o = r.ocr_result || r.ocrResult;
                return o && Number(o.edit_count || 0) > 0 && o.cleaned_text_original !== null;
            });
            return g;
        });
    }

    function fetchChooseList(silent) {
        abortChooseFetch();
        if (!silent) {
            revokeChooseBlobs();
            setChooseLoading(true);
            if (chooseWorkspace) chooseWorkspace.classList.add('hidden');
            if (chooseEmpty) chooseEmpty.classList.add('hidden');
        }
        var token = getChooseToken();
        if (!token) {
            stopChoosePolling();
            if (!silent) showChooseError('Sesi telah berakhir. Silakan login kembali.');
            return Promise.reject(new Error('NO_TOKEN'));
        }

        var url = '/api/references?per_page=' + CHOOSE_PER_PAGE + '&page=' + choosePage + '&q=' + encodeURIComponent(chooseQ);
        try { chooseAbort = (typeof AbortController !== 'undefined') ? new AbortController() : null; }
        catch (e) { chooseAbort = null; }
        var opts = { headers: { 'Authorization': 'Bearer ' + token, 'Accept': 'application/json' } };
        if (chooseAbort && chooseAbort.signal) opts.signal = chooseAbort.signal;

        return fetch(url, opts).then(function (res) {
            if (res.status === 401) throw new Error('UNAUTHORIZED');
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.json();
        }).then(function (json) {
            chooseAbort = null;
            if (!silent) setChooseLoading(false);
            var rows = json.data || [];
            var meta = json.meta || {};
            choosePage = meta.current_page || 1;
            chooseTotalPages = Math.max(1, meta.last_page || 1);
            chooseTotal = (meta.total !== undefined) ? meta.total : rows.length;
            if (meta.active_pool && typeof meta.active_pool === 'object') {
                chooseActivePool = {
                    primary_set_key: meta.active_pool.primary_set_key || null,
                    set_keys: Array.isArray(meta.active_pool.set_keys) ? meta.active_pool.set_keys : [],
                    count: Number(meta.active_pool.count || 0),
                    max_pool: Number(meta.active_pool.max_pool || 10)
                };
            }
            if (choosePoolBar && choosePoolSummary) {
                if (chooseActivePool.count > 0) {
                    choosePoolSummary.textContent = 'Pool Aktif: ' + chooseActivePool.count + ' / ' + chooseActivePool.max_pool + ' set';
                    choosePoolBar.classList.remove('hidden');
                } else {
                    choosePoolBar.classList.add('hidden');
                }
            }

            if (rows.length === 0 && choosePage > 1) {
                choosePage = choosePage - 1;
                updateChoosePager();
                fetchChooseList();
                return;
            }

            chooseSets = groupReferencesBySet(rows);
            if (!(silent && chooseEditingRefId)) {
                renderChooseMasterDetail();
            }
            updateChoosePager();
        }).catch(function (err) {
            if (err && err.name === 'AbortError') return;
            chooseAbort = null;
            if (!silent) setChooseLoading(false);
            updateChoosePager();
            if (err && err.message === 'UNAUTHORIZED') {
                stopChoosePolling();
                try { sessionStorage.removeItem('label_inspection_token'); } catch (e) { }
                showChooseError('Sesi telah berakhir. Silakan login kembali.');
            } else if (!silent) {
                showChooseError((err && err.message) || 'Gagal memuat daftar reference. Coba lagi.');
            }
        });
    }

    function chooseSetStatusBadge(set) {
        if (set.isActive) {
            return { text: chooseActivePool.count > 1 ? 'Utama' : 'Aktif', cls: 'bg-[#E9F7F0] text-[#157F4D] border-[#B7E4CD]' };
        }
        if (set.inPool) {
            return { text: 'Di Pool', cls: 'bg-[#EFF6FA] text-[#0B6E99] border-[#0B6E99]/30' };
        }
        if (!set.isComplete) {
            return {
                text: set.sheetCount > 1 ? ('Belum lengkap (' + set.completedSheets + '/' + set.sheetCount + ')') : 'Belum lengkap',
                cls: 'bg-[#FEF3C7] text-[#B45309] border-[#FDE68A]'
            };
        }
        if (set.hasFailedOcr) {
            return { text: 'OCR Gagal', cls: 'bg-[#E04438]/10 text-[#E04438] border-[#E04438]/30' };
        }
        if (set.hasPendingOcr) {
            return { text: 'OCR...', cls: 'bg-[#EFF6FA] text-[#0B6E99] border-[#0B6E99]/30' };
        }
        return null;
    }

    function getSelectedChooseSet() {
        for (var i = 0; i < chooseSets.length; i++) {
            if (chooseSets[i].key === chooseSelectedSetKey) return chooseSets[i];
        }
        return null;
    }

    // ===== C4: Render Master-Detail & Lazy Image Cache =====
    function renderChooseMasterDetail() {
        if (!chooseList) return;
        chooseList.innerHTML = '';

        if (!chooseSets.length) {
            if (chooseWorkspace) chooseWorkspace.classList.add('hidden');
            if (chooseEmpty) chooseEmpty.classList.remove('hidden');
            if (chooseSetCount) chooseSetCount.textContent = '0 set';
            stopChoosePolling();
            return;
        }

        if (chooseEmpty) chooseEmpty.classList.add('hidden');
        if (chooseWorkspace) chooseWorkspace.classList.remove('hidden');
        if (chooseSetCount) chooseSetCount.textContent = chooseSets.length + ' set';

        // Pertahankan pilihan aktif saat silent polling; jika belum ada, pilih yang Aktif atau item pertama
        var current = getSelectedChooseSet();
        if (!current) {
            var activeSet = null;
            for (var i = 0; i < chooseSets.length; i++) {
                if (chooseSets[i].isActive) { activeSet = chooseSets[i]; break; }
            }
            current = activeSet || chooseSets[0];
            chooseSelectedSetKey = current.key;
            chooseInspActiveTab = '1';
        }

        var anyPending = false;
        chooseSets.forEach(function (set) {
            if (set.hasPendingOcr) anyPending = true;
            var isSelected = set.key === chooseSelectedSetKey;
            var badge = chooseSetStatusBadge(set);
            var dateStr = formatChooseDate(set.createdAt);
            var sheetLabel = set.sheetCount > 1 ? (set.sheetCount + ' Lembar') : '1 Lembar';
            var tplTag = set.templateId || '-';
            var creatorTag = set.createdByName ? ('Oleh ' + set.createdByName) : '';
            var metaParts = [sheetLabel, tplTag];
            if (creatorTag) metaParts.push(creatorTag);
            if (dateStr && dateStr !== '-') metaParts.push(dateStr);
            if (set.hasEditedOcr) metaParts.push('Teks diedit');
            var metaLine = metaParts.join(' · ');

            var btn = document.createElement('button');
            btn.type = 'button';
            btn.setAttribute('role', 'option');
            btn.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            btn.dataset.setKey = set.key;
            btn.className = 'choose-set-item w-full text-left px-3.5 py-3 transition border-l-[3px] focus:outline-none ' +
                (isSelected
                    ? 'bg-[#EFF6FA] border-l-[#0B6E99]'
                    : 'bg-white border-l-transparent hover:bg-[#F6F7F9]');

            btn.innerHTML =
                '<div class="flex items-center justify-between gap-2">' +
                '<p class="min-w-0 flex-1 text-[13px] font-semibold text-[#141A21] truncate" title="' + escChooseHtml(set.title) + '">' + escChooseHtml(set.title) + '</p>' +
                (badge ? '<span class="shrink-0 px-2 py-0.5 rounded-full text-[10px] font-semibold border ' + badge.cls + '">' + escChooseHtml(badge.text) + '</span>' : '') +
                '</div>' +
                '<p class="mt-1 text-[11px] text-[#5B6673] truncate tabular-nums">' + escChooseHtml(metaLine) + '</p>';

            btn.addEventListener('click', function () {
                selectChooseSet(set.key, true);
            });
            chooseList.appendChild(btn);
        });

        renderChooseInspector();

        if (anyPending) startChoosePolling();
        else stopChoosePolling();
    }

    function selectChooseSet(setKey, scrollOnMobile) {
        if (chooseSelectedSetKey !== setKey) {
            chooseSelectedSetKey = setKey;
            chooseInspActiveTab = '1';
            chooseEditingRefId = null;
        }
        // Perbarui highlight daftar kiri tanpa rebuild seluruh DOM
        if (chooseList) {
            Array.prototype.forEach.call(chooseList.querySelectorAll('.choose-set-item'), function (el) {
                var active = el.dataset.setKey === chooseSelectedSetKey;
                el.setAttribute('aria-selected', active ? 'true' : 'false');
                el.className = 'choose-set-item w-full text-left px-3.5 py-3 transition border-l-[3px] focus:outline-none ' +
                    (active
                        ? 'bg-[#EFF6FA] border-l-[#0B6E99]'
                        : 'bg-white border-l-transparent hover:bg-[#F6F7F9]');
            });
        }
        renderChooseInspector();
        if (scrollOnMobile && chooseInspectorPane && window.innerWidth < 1024) {
            try { chooseInspectorPane.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); } catch (e) { }
        }
    }

    function loadChooseRefImage(refId, imgEl, loadingEl) {
        if (!refId || !imgEl) return;
        if (chooseImageCache[refId]) {
            imgEl.src = chooseImageCache[refId];
            imgEl.classList.remove('hidden');
            if (loadingEl) loadingEl.classList.add('hidden');
            return;
        }
        var token = getChooseToken();
        if (!token) {
            if (loadingEl) loadingEl.textContent = 'Sesi berakhir';
            return;
        }
        if (!chooseImagePromises[refId]) {
            chooseImagePromises[refId] = fetch('/api/references/' + encodeURIComponent(refId) + '/image', {
                headers: { 'Authorization': 'Bearer ' + token, 'Accept': 'image/*' }
            }).then(function (res) {
                if (!res.ok) throw new Error('img');
                return res.blob();
            }).then(function (blob) {
                var u = URL.createObjectURL(blob);
                chooseBlobUrls.push(u);
                chooseImageCache[refId] = u;
                return u;
            }).catch(function (err) {
                delete chooseImagePromises[refId];
                throw err;
            });
        }
        chooseImagePromises[refId].then(function (url) {
            if (!imgEl.isConnected) return;
            imgEl.src = url;
            imgEl.classList.remove('hidden');
            if (loadingEl) loadingEl.classList.add('hidden');
        }).catch(function () {
            if (!imgEl.isConnected) return;
            if (loadingEl) loadingEl.textContent = 'Gambar tak tersedia';
        });
    }

    function renderChooseInspector() {
        var set = getSelectedChooseSet();
        if (!set) {
            if (chooseInspectorEmpty) chooseInspectorEmpty.classList.remove('hidden');
            if (chooseInspectorBody) chooseInspectorBody.classList.add('hidden');
            return;
        }
        if (chooseInspectorEmpty) chooseInspectorEmpty.classList.add('hidden');
        if (chooseInspectorBody) chooseInspectorBody.classList.remove('hidden');

        // Header
        if (chooseInspTitle) {
            chooseInspTitle.textContent = set.title;
            chooseInspTitle.title = set.title;
        }
        if (chooseInspMeta) {
            var sheetTxt = set.sheetCount > 1 ? (set.sheetCount + ' Lembar') : '1 Lembar';
            var tplTxt = set.templateId ? (set.templateId + (set.templateName && set.templateName !== set.title ? ' (' + set.templateName + ')' : '')) : '-';
            var dtTxt = formatChooseDate(set.createdAt);
            var inspParts = [sheetTxt, 'Template: ' + tplTxt];
            if (set.createdByName) {
                inspParts.push('Oleh: ' + set.createdByName + (set.createdByNik ? ' (' + set.createdByNik + ')' : ''));
            }
            if (set.matchKeywords) {
                inspParts.push('Kata kunci: ' + set.matchKeywords);
            }
            if (dtTxt && dtTxt !== '-') inspParts.push(dtTxt);
            chooseInspMeta.textContent = inspParts.join(' · ');
        }
        if (chooseInspStatus) {
            var badge = chooseSetStatusBadge(set) || { text: 'Siap dipakai', cls: 'bg-[#EFF6FA] text-[#0B6E99] border-[#0B6E99]/30' };
            chooseInspStatus.textContent = badge.text;
            chooseInspStatus.className = 'shrink-0 px-2.5 py-1 rounded-full text-xs font-semibold border ' + badge.cls;
        }

        // Validasi tab aktif pada set ini
        if (set.sheetCount <= 1) {
            chooseInspActiveTab = '1';
        } else if (chooseInspActiveTab !== 'all') {
            var nTab = parseInt(chooseInspActiveTab, 10) || 1;
            if (nTab < 1 || nTab > set.sheetCount) chooseInspActiveTab = '1';
        }

        // Strip Tab Lembar (L1 | L2 | ... | Semua) — hanya tampil untuk multi-lembar
        if (chooseInspSheetTabs) {
            chooseInspSheetTabs.innerHTML = '';
            if (set.sheetCount > 1) {
                chooseInspSheetTabs.classList.remove('hidden');
                for (var s = 1; s <= set.sheetCount; s++) {
                    (function (sheetNum) {
                        var sh = set.sheets[sheetNum] || { isComplete: false, hasFailedOcr: false };
                        var isTabActive = chooseInspActiveTab === String(sheetNum);
                        var tabBtn = document.createElement('button');
                        tabBtn.type = 'button';
                        tabBtn.setAttribute('role', 'tab');
                        tabBtn.setAttribute('aria-selected', isTabActive ? 'true' : 'false');
                        tabBtn.className = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold border transition ' +
                            (isTabActive
                                ? 'bg-[#0B6E99] text-white border-[#0B6E99] shadow-xs'
                                : 'bg-[#F6F7F9] text-[#141A21] border-[#DCE1E7] hover:bg-[#EFF6FA]');
                        var dot = '';
                        if (!sh.isComplete) {
                            dot = '<span class="w-1.5 h-1.5 rounded-full ' + (isTabActive ? 'bg-amber-300' : 'bg-amber-500') + '" title="Lembar belum lengkap"></span>';
                        } else if (sh.hasFailedOcr) {
                            dot = '<span class="w-1.5 h-1.5 rounded-full ' + (isTabActive ? 'bg-red-200' : 'bg-[#E04438]') + '" title="OCR gagal"></span>';
                        }
                        tabBtn.innerHTML = '<span>L' + sheetNum + '</span>' + dot;
                        tabBtn.addEventListener('click', function () {
                            chooseInspActiveTab = String(sheetNum);
                            renderChooseInspector();
                        });
                        chooseInspSheetTabs.appendChild(tabBtn);
                    })(s);
                }
                var allActive = chooseInspActiveTab === 'all';
                var allBtn = document.createElement('button');
                allBtn.type = 'button';
                allBtn.setAttribute('role', 'tab');
                allBtn.setAttribute('aria-selected', allActive ? 'true' : 'false');
                allBtn.className = 'inline-flex items-center gap-1 px-3 py-1.5 rounded-lg text-xs font-semibold border transition ' +
                    (allActive
                        ? 'bg-[#0B6E99] text-white border-[#0B6E99] shadow-xs'
                        : 'bg-white text-[#5B6673] border-[#DCE1E7] hover:bg-[#F6F7F9] hover:text-[#141A21]');
                allBtn.textContent = 'Semua Lembar';
                allBtn.addEventListener('click', function () {
                    chooseInspActiveTab = 'all';
                    renderChooseInspector();
                });
                chooseInspSheetTabs.appendChild(allBtn);
            } else {
                chooseInspSheetTabs.classList.add('hidden');
            }
        }

        // Render Specimen Stage
        if (chooseInspStage) {
            chooseInspStage.innerHTML = '';
            if (chooseInspActiveTab === 'all' && set.sheetCount > 1) {
                renderChooseAllSheetsStage(set);
            } else {
                var activeNo = parseInt(chooseInspActiveTab, 10) || 1;
                renderChooseSingleSheetStage(set, activeNo);
            }
        }

        // Note / Status footer
        if (chooseInspNote) {
            if (!set.isComplete) {
                chooseInspNote.className = 'mt-3 text-xs font-medium text-[#B45309]';
                chooseInspNote.textContent = 'Belum lengkap: ' + set.missingReasons.slice(0, 2).join('; ') + (set.missingReasons.length > 2 ? ' (+' + (set.missingReasons.length - 2) + ' lainnya)' : '');
            } else if (set.hasFailedOcr) {
                chooseInspNote.className = 'mt-3 text-xs font-medium text-[#E04438]';
                chooseInspNote.textContent = 'Sebagian hasil OCR gagal — silakan buat ulang acuan ini sebelum digunakan di Check Label.';
            } else if (set.hasPendingOcr) {
                chooseInspNote.className = 'mt-3 text-xs font-medium text-[#0B6E99]';
                chooseInspNote.textContent = 'OCR sedang diproses di latar belakang — tombol Gunakan akan aktif otomatis setelah selesai.';
            } else {
                var curNo = parseInt(chooseInspActiveTab, 10) || 1;
                var curSh = set.sheets[curNo] || { rows: [] };
                chooseInspNote.className = 'mt-3 text-xs text-[#5B6673]';
                chooseInspNote.textContent = chooseInspActiveTab === 'all'
                    ? (set.sheetCount + ' lembar · ' + set.allRows.length + ' label acuan siap dipakai.')
                    : ('Lembar ' + curNo + ' dari ' + set.sheetCount + ' · ' + curSh.rows.length + ' label acuan · OCR siap.');
            }
        }

        // Action buttons
        if (chooseInspUseBtn) {
            chooseInspUseBtn.onclick = null;
            if (!set.isComplete) {
                chooseInspUseBtn.disabled = true;
                chooseInspUseBtn.textContent = 'Set Belum Lengkap';
                chooseInspUseBtn.title = set.missingReasons.join(', ');
            } else if (set.hasFailedOcr) {
                chooseInspUseBtn.disabled = true;
                chooseInspUseBtn.textContent = 'OCR Gagal';
                chooseInspUseBtn.title = 'OCR gagal pada salah satu label';
            } else if (set.hasPendingOcr) {
                chooseInspUseBtn.disabled = true;
                chooseInspUseBtn.innerHTML = '<span class="inline-flex items-center gap-1.5"><svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg> Menunggu OCR...</span>';
                chooseInspUseBtn.title = 'OCR masih diproses';
            } else {
                chooseInspUseBtn.disabled = false;
                chooseInspUseBtn.textContent = set.sheetCount > 1
                    ? ('Gunakan Set (' + set.sheetCount + ' Lembar)')
                    : 'Gunakan Reference';
                chooseInspUseBtn.title = 'Aktifkan set acuan ini dan buka Check Label';
                chooseInspUseBtn.onclick = function () {
                    activateChooseSet(set, chooseInspUseBtn);
                };
            }
        }

        if (chooseInspPoolBtn) {
            var setKeyForPool = set.templateSetKey || set.sessionKey || ('single-' + (set.allRows[0] ? set.allRows[0].id : ''));
            var canPool = set.isComplete && !set.hasFailedOcr && !set.hasPendingOcr && !!setKeyForPool;
            chooseInspPoolBtn.disabled = !canPool;
            if (set.inPool) {
                chooseInspPoolBtn.textContent = (chooseActivePool.count <= 1) ? 'Aktif di Pool' : 'Keluarkan dari Pool';
                chooseInspPoolBtn.disabled = !canPool || chooseActivePool.count <= 1;
                chooseInspPoolBtn.className = 'inline-flex items-center justify-center gap-1.5 px-3.5 py-2.5 rounded-xl border border-[#DCE1E7] bg-white text-[#5B6673] hover:text-[#E04438] hover:border-[#E04438]/40 text-xs font-semibold transition disabled:opacity-50 disabled:cursor-not-allowed';
                chooseInspPoolBtn.onclick = function () {
                    toggleChoosePoolMembership(setKeyForPool, 'remove', chooseInspPoolBtn);
                };
            } else {
                chooseInspPoolBtn.textContent = '+ Tambah ke Pool';
                chooseInspPoolBtn.className = 'inline-flex items-center justify-center gap-1.5 px-3.5 py-2.5 rounded-xl border border-[#0B6E99]/40 bg-[#EFF6FA] text-[#0B6E99] hover:bg-[#0B6E99] hover:text-white text-xs font-semibold transition disabled:opacity-50 disabled:cursor-not-allowed';
                chooseInspPoolBtn.onclick = function () {
                    toggleChoosePoolMembership(setKeyForPool, 'add', chooseInspPoolBtn);
                };
            }
        }

        if (chooseInspEditOcrBtn) {
            var activeSheetNo = (chooseInspActiveTab === 'all') ? 1 : (parseInt(chooseInspActiveTab, 10) || 1);
            var activeSheetObj = (set.sheets && set.sheets[activeSheetNo]) ? set.sheets[activeSheetNo] : null;
            var sheetEditableRows = [];
            if (activeSheetObj) {
                [activeSheetObj.front1, activeSheetObj.front2, activeSheetObj.back1, activeSheetObj.back2].forEach(function (rr) {
                    if (!rr) return;
                    var inf = extractChooseOcrInfo(rr);
                    if (inf && inf.ocrId && inf.status !== 'processing' && inf.status !== 'missing') {
                        sheetEditableRows.push({ ref: rr, info: inf });
                    }
                });
            }
            if (!sheetEditableRows.length && Array.isArray(set.allRows)) {
                set.allRows.forEach(function (rr) {
                    var inf = extractChooseOcrInfo(rr);
                    if (inf && inf.ocrId && inf.status !== 'processing' && inf.status !== 'missing') {
                        sheetEditableRows.push({ ref: rr, info: inf });
                    }
                });
            }
            var isEditingSet = !!(chooseEditingRefId && Array.isArray(set.allRows) && set.allRows.some(function (r) { return r && r.id === chooseEditingRefId; }));
            chooseInspEditOcrBtn.disabled = sheetEditableRows.length === 0;
            chooseInspEditOcrBtn.title = sheetEditableRows.length
                ? (isEditingSet ? 'Tutup editor teks OCR' : 'Buka editor untuk mengoreksi teks hasil pembacaan model OCR')
                : 'Hasil OCR belum tersedia untuk diedit';
            var editSpan = chooseInspEditOcrBtn.querySelector('span');
            if (editSpan) {
                editSpan.textContent = isEditingSet ? 'Tutup Edit OCR' : 'Edit Teks OCR';
            }
            chooseInspEditOcrBtn.onclick = function () {
                if (isEditingSet) {
                    chooseEditingRefId = null;
                    renderChooseMasterDetail();
                    return;
                }
                if (!sheetEditableRows.length) return;
                if (chooseInspActiveTab === 'all') {
                    chooseInspActiveTab = String(sheetEditableRows[0].ref.sheet_no || 1);
                }
                var nonBlank = null;
                for (var ei = 0; ei < sheetEditableRows.length; ei++) {
                    if (!sheetEditableRows[ei].info.isBlank && String(sheetEditableRows[ei].info.text || '').trim() !== '') {
                        nonBlank = sheetEditableRows[ei];
                        break;
                    }
                }
                var targetEntry = nonBlank || sheetEditableRows[0];
                chooseEditingRefId = targetEntry.ref.id;
                renderChooseMasterDetail();
                if (chooseInspStage) {
                    setTimeout(function () {
                        try { chooseInspStage.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); } catch (e) {}
                    }, 40);
                }
            };
        }

        if (chooseInspRenameBtn) {
            chooseInspRenameBtn.onclick = function () {
                openRenameChooseModal(set);
            };
        }

        if (chooseInspDeleteBtn) {
            chooseInspDeleteBtn.onclick = function () {
                promptDeleteChooseSet(set);
            };
        }
    }

    function createSpecimenSlotEl(ref, sideLabel, slotNum, heightClass) {
        var box = document.createElement('div');
        box.className = 'relative rounded-lg overflow-hidden flex items-center justify-center ' + (heightClass || 'h-40 sm:h-48') + ' ' +
            (ref ? 'bg-[#11161C] border border-white/10' : 'bg-[#242B33] border border-dashed border-white/20');

        if (slotNum) {
            var numPill = document.createElement('span');
            numPill.className = 'absolute top-1.5 left-1.5 z-10 px-1.5 py-0.5 rounded text-[10px] font-bold bg-black/65 text-white/90 border border-white/15 tabular-nums';
            numPill.textContent = String(slotNum);
            box.appendChild(numPill);
        }

        if (!ref) {
            var miss = document.createElement('span');
            miss.className = 'text-[11px] text-white/55 px-2 text-center';
            miss.textContent = 'Belum ada ' + sideLabel + (slotNum ? (' ' + slotNum) : '');
            box.appendChild(miss);
            return box;
        }

        var loader = document.createElement('span');
        loader.className = 'text-[11px] text-white/60';
        loader.textContent = 'Memuat...';
        var img = document.createElement('img');
        img.alt = sideLabel + (slotNum ? (' ' + slotNum) : '');
        img.className = 'hidden w-full h-full object-contain transition-transform duration-200 select-none cursor-zoom-in';
        var isZoomed = false;
        box.title = 'Klik untuk perbesar / perkecil foto label';
        box.addEventListener('click', function () {
            if (img.classList.contains('hidden')) return;
            isZoomed = !isZoomed;
            img.style.transform = isZoomed ? 'scale(1.65)' : 'scale(1)';
            img.classList.toggle('cursor-zoom-in', !isZoomed);
            img.classList.toggle('cursor-zoom-out', isZoomed);
            box.classList.toggle('overflow-auto', isZoomed);
            box.classList.toggle('overflow-hidden', !isZoomed);
        });
        box.appendChild(loader);
        box.appendChild(img);
        loadChooseRefImage(ref.id, img, loader);
        return box;
    }

    function extractChooseOcrInfo(ref) {
        if (!ref) return null;
        var o = ref.ocr_result || ref.ocrResult || null;
        if (!o) {
            return {
                status: 'missing',
                text: '',
                isBlank: false,
                engine: '',
                detModel: '',
                recModel: '',
                procTime: null,
                error: '',
                boldLines: null,
                iconSummary: null
            };
        }
        var ext = (o.external_response && typeof o.external_response === 'object') ? o.external_response : {};
        var rawTxt = (o.cleaned_text != null && String(o.cleaned_text) !== '')
            ? String(o.cleaned_text)
            : (o.raw_text != null ? String(o.raw_text) : '');
        var trimmed = rawTxt.trim();
        var isBlank = trimmed.toLowerCase() === 'none';
        var boldLines = (!isBlank && Array.isArray(ext.bold_lines)) ? ext.bold_lines : null;
        var iconSummary = (!isBlank && ext.icon_summary && typeof ext.icon_summary === 'object') ? ext.icon_summary : null;
        var lineScores = null;
        if (Array.isArray(ext.line_scores) && ext.line_scores.length) {
            lineScores = ext.line_scores;
        } else if (Array.isArray(ext.lines) && ext.lines.length) {
            var parsedScores = ext.lines.map(function (ln) {
                return (ln && ln.rec_score != null && !isNaN(Number(ln.rec_score))) ? Number(ln.rec_score) : null;
            }).filter(function (v) { return v !== null; });
            if (parsedScores.length) lineScores = parsedScores;
        }

        return {
            ocrId: o.id || null,
            status: o.status || 'unknown',
            text: rawTxt,
            isBlank: isBlank,
            engine: o.engine || ext.engine || '',
            detModel: o.det_model || '',
            recModel: o.rec_model || '',
            procTime: (o.processing_time_seconds != null && !isNaN(Number(o.processing_time_seconds)))
                ? Number(o.processing_time_seconds)
                : null,
            error: o.error || '',
            boldLines: boldLines,
            iconSummary: iconSummary,
            lineScores: lineScores,
            editedByName: o.edited_by_name || '',
            editedAt: o.edited_at || null,
            editNote: o.edit_note || '',
            editCount: Number(o.edit_count || 0),
            originalText: (o.cleaned_text_original !== undefined && o.cleaned_text_original !== null) ? String(o.cleaned_text_original) : null
        };
    }

    function applyUpdatedOcrToChooseRef(ref, updatedOcr) {
        if (!ref || !updatedOcr) return;
        ref.ocr_result = updatedOcr;
        if (ref.ocrResult) ref.ocrResult = updatedOcr;
        var curSet = getSelectedChooseSet();
        if (curSet && Array.isArray(curSet.allRows)) {
            curSet.hasEditedOcr = curSet.allRows.some(function (r) {
                var o = r.ocr_result || r.ocrResult;
                return o && Number(o.edit_count || 0) > 0 && o.cleaned_text_original !== null;
            });
        }
    }

    function fetchChooseTypoSuggestions(text, lineScores) {
        var token = getChooseToken();
        if (!token) return Promise.reject(new Error('Sesi berakhir.'));
        var payload = {
            text: String(text || ''),
            mode: 'reference'
        };
        if (Array.isArray(lineScores) && lineScores.length) {
            payload.line_scores = lineScores;
        }
        return fetch('/api/ocr/suggest-corrections', {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + token,
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(payload)
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (json) {
                if (!res.ok || !json || !json.success) {
                    return { unavailable: true, data: { suggestions: [], flags: [] } };
                }
                return {
                    unavailable: !!json.unavailable,
                    data: json.data || { suggestions: [], flags: [] }
                };
            });
        }).catch(function () {
            return { unavailable: true, data: { suggestions: [], flags: [] } };
        });
    }

    function resolveSugLineIdx(sug) {
        if (!sug || typeof sug !== 'object') return -1;
        if (sug.line_index !== undefined && sug.line_index !== null && !isNaN(Number(sug.line_index))) {
            return Number(sug.line_index);
        }
        if (sug.line !== undefined && sug.line !== null && !isNaN(Number(sug.line))) {
            return Math.max(0, Number(sug.line) - 1);
        }
        return -1;
    }

    function applyTypoSuggestionReplacement(text, sug, replacement) {
        var raw = String(text || '');
        var lines = raw.split(/\r?\n/);
        var lineIdx = resolveSugLineIdx(sug);
        var orig = String((sug && sug.original) || '');
        var next = String(replacement || '');
        if (!orig || !next) return raw;

        if (!isNaN(lineIdx) && lineIdx >= 0 && lineIdx < lines.length) {
            var line = lines[lineIdx];
            var span = Array.isArray(sug.span)
                ? sug.span
                : ((sug && sug.start !== undefined && sug.end !== undefined) ? [sug.start, sug.end] : null);
            if (span && span.length === 2) {
                var s0 = Number(span[0]);
                var s1 = Number(span[1]);
                if (!isNaN(s0) && !isNaN(s1) && line.slice(s0, s1) === orig) {
                    lines[lineIdx] = line.slice(0, s0) + next + line.slice(s1);
                    return lines.join('\n');
                }
            }
            var idx = line.indexOf(orig);
            if (idx !== -1) {
                lines[lineIdx] = line.slice(0, idx) + next + line.slice(idx + orig.length);
                return lines.join('\n');
            }
        }
        return raw;
    }

    function saveChooseOcrEdit(ref, sideHint, newText, note, force, acceptedSuggestions) {
        var token = getChooseToken();
        if (!token || !ref || !ref.id) return Promise.reject(new Error('Sesi berakhir.'));
        var url = '/api/references/' + encodeURIComponent(ref.id) + '/ocr-text' + (force ? '?force=1' : '');
        var body = {
            text: newText,
            side: (sideHint === 'front' || sideHint === 'back' || sideHint === 'single') ? sideHint : (ref.side || 'front')
        };
        if (note && String(note).trim() !== '') {
            body.note = String(note).trim();
        }
        if (Array.isArray(acceptedSuggestions) && acceptedSuggestions.length) {
            body.suggestions_accepted = acceptedSuggestions;
        }
        return fetch(url, {
            method: 'PATCH',
            headers: {
                'Authorization': 'Bearer ' + token,
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(body)
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (json) {
                return { status: res.status, ok: res.ok, json: json };
            });
        }).then(function (resp) {
            if (resp.status === 409 && resp.json && resp.json.error === 'recently_used' && !force) {
                var okForce = window.confirm((resp.json.message || 'Reference ini baru saja dipakai Check.') + '\n\nTetap simpan perubahan teks?');
                if (!okForce) {
                    var abortErr = new Error('CANCELLED');
                    abortErr.isCancelled = true;
                    throw abortErr;
                }
                return saveChooseOcrEdit(ref, sideHint, newText, note, true, acceptedSuggestions);
            }
            if (!resp.ok || !resp.json || !resp.json.success) {
                throw new Error((resp.json && resp.json.message) || ('Gagal menyimpan (' + resp.status + ')'));
            }
            applyUpdatedOcrToChooseRef(ref, resp.json.data);
            chooseEditingRefId = null;
            renderChooseMasterDetail();
            return resp.json.data;
        });
    }

    function revertChooseOcrEdit(ref, force) {
        var token = getChooseToken();
        if (!token || !ref || !ref.id) return Promise.reject(new Error('Sesi berakhir.'));
        var url = '/api/references/' + encodeURIComponent(ref.id) + '/ocr-text/revert' + (force ? '?force=1' : '');
        return fetch(url, {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + token,
                'Accept': 'application/json'
            }
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (json) {
                return { status: res.status, ok: res.ok, json: json };
            });
        }).then(function (resp) {
            if (resp.status === 409 && resp.json && resp.json.error === 'recently_used' && !force) {
                var okForce = window.confirm((resp.json.message || 'Reference ini baru saja dipakai Check.') + '\n\nTetap kembalikan ke hasil asli model?');
                if (!okForce) {
                    var abortErr = new Error('CANCELLED');
                    abortErr.isCancelled = true;
                    throw abortErr;
                }
                return revertChooseOcrEdit(ref, true);
            }
            if (!resp.ok || !resp.json || !resp.json.success) {
                throw new Error((resp.json && resp.json.message) || ('Gagal mengembalikan (' + resp.status + ')'));
            }
            applyUpdatedOcrToChooseRef(ref, resp.json.data);
            chooseEditingRefId = null;
            renderChooseMasterDetail();
            return resp.json.data;
        });
    }

    function loadChooseOcrHistory(ocrId, containerEl) {
        var token = getChooseToken();
        if (!token || !ocrId || !containerEl) return;
        containerEl.innerHTML = '<div class="text-[11px] text-[#5B6673]">Memuat riwayat edit...</div>';
        fetch('/api/ocr-text-edits?target_type=reference_ocr_result&target_id=' + encodeURIComponent(ocrId), {
            headers: { 'Authorization': 'Bearer ' + token, 'Accept': 'application/json' }
        }).then(function (res) {
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return res.json();
        }).then(function (json) {
            var list = (json && Array.isArray(json.data)) ? json.data : [];
            if (!list.length) {
                containerEl.innerHTML = '<div class="text-[11px] text-[#5B6673]">Belum ada catatan perubahan.</div>';
                return;
            }
            containerEl.innerHTML = '';
            list.forEach(function (item) {
                var row = document.createElement('div');
                row.className = 'py-1.5 border-t border-[#EEF1F4] first:border-t-0 text-[11px] space-y-0.5';
                var actionTxt = item.action === 'revert' ? 'Kembalikan ke asli' : 'Edit teks';
                var whoTxt = (item.editor_name || '-') + (item.editor_nik ? (' (' + item.editor_nik + ')') : '');
                var whenTxt = item.created_at ? formatChooseDate(item.created_at) : '';
                var headerHtml = '<div class="flex flex-wrap items-center justify-between gap-1 text-[#141A21]">' +
                    '<span class="font-semibold">' + escChooseHtml(actionTxt) + ' · ' + escChooseHtml(whoTxt) + '</span>' +
                    '<span class="text-[#5B6673] tabular-nums">' + escChooseHtml(whenTxt) + '</span>' +
                    '</div>';
                var noteHtml = item.note ? ('<div class="text-[#5B6673]">Catatan: ' + escChooseHtml(item.note) + '</div>') : '';
                row.innerHTML = headerHtml + noteHtml;
                containerEl.appendChild(row);
            });
        }).catch(function () {
            containerEl.innerHTML = '<div class="text-[11px] text-[#E04438]">Gagal memuat riwayat edit.</div>';
        });
    }

    function formatChooseOcrEngineLabel(info) {
        if (!info || !info.engine) return 'Model OCR';
        var eng = String(info.engine).toLowerCase();
        var base = eng;
        if (eng === 'paddle' || eng === 'rapidocr') base = 'RapidOCR';
        else if (eng === 'surya') base = 'Surya OCR';
        else if (eng === 'vitstr') base = 'ViTSTR-Tiny';
        else if (eng === 'tesseract') base = 'Tesseract';
        if (info.recModel) {
            base += ' · ' + info.recModel;
        }
        return base;
    }

    function createChooseOcrDrawerEl(options) {
        var refs = options.refs || []; // [{ label, ref }]
        var wrap = document.createElement('div');
        wrap.className = 'rounded-xl border border-[#DCE1E7] bg-white overflow-hidden';

        var hdr = document.createElement('div');
        hdr.className = 'px-3 py-2 bg-[#FAFBFD] border-b border-[#EEF1F4] flex flex-wrap items-center justify-between gap-2';

        var leftSide = document.createElement('div');
        leftSide.className = 'flex items-center gap-2 min-w-0';

        var titleEl = document.createElement('span');
        titleEl.className = 'text-xs font-semibold text-[#141A21]';
        titleEl.textContent = 'Hasil OCR';
        leftSide.appendChild(titleEl);

        var rightSide = document.createElement('div');
        rightSide.className = 'flex items-center gap-2.5 text-[11px] shrink-0';

        var metaText = document.createElement('span');
        metaText.className = 'text-[#5B6673] tabular-nums';

        var copyBtn = document.createElement('button');
        copyBtn.type = 'button';
        copyBtn.className = 'hidden font-semibold text-[#0B6E99] hover:underline cursor-pointer';
        copyBtn.textContent = 'Salin';

        var editBtn = document.createElement('button');
        editBtn.type = 'button';
        editBtn.className = 'hidden font-semibold text-[#141A21] hover:text-[#0B6E99] hover:underline cursor-pointer';
        editBtn.textContent = 'Edit teks';

        rightSide.appendChild(metaText);
        rightSide.appendChild(copyBtn);
        rightSide.appendChild(editBtn);

        var bodyWrap = document.createElement('div');
        bodyWrap.className = 'p-3';

        var pre = document.createElement('pre');
        pre.className = 'text-xs font-mono text-[#141A21] whitespace-pre-wrap break-words max-h-40 overflow-y-auto leading-relaxed';
        bodyWrap.appendChild(pre);

        var editFormWrap = document.createElement('div');
        editFormWrap.className = 'hidden space-y-2';
        bodyWrap.appendChild(editFormWrap);

        var auditFooter = document.createElement('div');
        auditFooter.className = 'hidden mt-2 pt-2 border-t border-[#EEF1F4] flex flex-wrap items-center justify-between gap-2 text-[11px] text-[#5B6673]';
        bodyWrap.appendChild(auditFooter);

        var historyBox = document.createElement('div');
        historyBox.className = 'hidden mt-2 px-2.5 py-1.5 rounded-lg bg-[#F6F7F9] border border-[#DCE1E7]';
        bodyWrap.appendChild(historyBox);

        var activeIdx = (typeof options.initialIndex === 'number') ? options.initialIndex : 0;
        var tabBtns = [];

        function renderSlot(idx) {
            activeIdx = idx;
            for (var b = 0; b < tabBtns.length; b++) {
                var isOn = (b === activeIdx);
                tabBtns[b].className = 'px-2.5 py-1 rounded-full text-[11px] font-semibold border transition cursor-pointer ' +
                    (isOn
                        ? 'bg-[#0B6E99] text-white border-[#0B6E99]'
                        : 'bg-white text-[#141A21] border-[#DCE1E7] hover:bg-[#EFF6FA]');
            }

            // Clear any previous icon strip inserted by renderSplitIconStrip
            renderSplitIconStrip(pre, null);
            editFormWrap.classList.add('hidden');
            editFormWrap.innerHTML = '';
            auditFooter.classList.add('hidden');
            auditFooter.innerHTML = '';
            historyBox.classList.add('hidden');
            historyBox.innerHTML = '';
            pre.classList.remove('hidden');

            var entry = refs[activeIdx] || {};
            var ref = entry.ref || null;
            if (!ref) {
                metaText.textContent = 'Belum ada data';
                metaText.className = 'text-[#5B6673]';
                copyBtn.classList.add('hidden');
                editBtn.classList.add('hidden');
                pre.className = 'text-xs italic text-[#5B6673]';
                pre.textContent = 'Belum ada foto acuan untuk slot ini.';
                return;
            }

            var info = extractChooseOcrInfo(ref);
            var metaParts = [formatChooseOcrEngineLabel(info)];
            if (info.procTime !== null) metaParts.push(info.procTime.toFixed(1) + 's');
            if (info.originalText !== null && info.editCount > 0) metaParts.push('Diedit');

            var canEditSlot = !!(info.ocrId && info.status !== 'processing' && info.status !== 'missing');
            var isEditingThis = !!(canEditSlot && chooseEditingRefId === ref.id);

            if (canEditSlot) {
                editBtn.classList.remove('hidden');
                editBtn.className = isEditingThis
                    ? 'inline-flex items-center gap-1 px-2.5 py-1 rounded-md border border-[#DCE1E7] bg-white text-[#5B6673] hover:text-[#141A21] text-[11px] font-semibold transition cursor-pointer'
                    : 'inline-flex items-center gap-1 px-2.5 py-1 rounded-md border border-[#0B6E99]/35 bg-[#EFF6FA] text-[#0B6E99] hover:bg-[#0B6E99] hover:text-white text-[11px] font-semibold transition cursor-pointer';
                editBtn.textContent = isEditingThis ? 'Tutup editor' : 'Edit teks';
                editBtn.onclick = function () {
                    chooseEditingRefId = isEditingThis ? null : ref.id;
                    if (typeof renderChooseMasterDetail === 'function') {
                        renderChooseMasterDetail();
                    } else {
                        renderSlot(activeIdx);
                    }
                };
            } else {
                editBtn.classList.add('hidden');
            }

            if (isEditingThis) {
                copyBtn.classList.add('hidden');
                pre.classList.add('hidden');
                editFormWrap.classList.remove('hidden');
                editFormWrap.className = 'space-y-3';

                // Header konteks proofreading
                var wbBar = document.createElement('div');
                wbBar.className = 'flex flex-wrap items-center justify-between gap-2 text-xs text-[#5B6673]';
                wbBar.innerHTML = '<span class="font-medium text-[#141A21]">Cocokkan teks dengan foto di samping</span>' +
                    '<span class="text-[11px]">Ctrl+Enter simpan · Esc batal</span>';

                // Unified line-numbered editor frame (no nested boxes)
                var editorFrame = document.createElement('div');
                editorFrame.className = 'rounded-lg border border-[#CBD5E1] bg-white overflow-hidden transition-shadow focus-within:ring-2 focus-within:ring-[#0B6E99]/25 focus-within:border-[#0B6E99]';

                var codeSurface = document.createElement('div');
                codeSurface.className = 'flex items-stretch';

                var gutter = document.createElement('pre');
                gutter.setAttribute('aria-hidden', 'true');
                gutter.className = 'w-9 shrink-0 select-none bg-[#F8FAFC] border-r border-[#E2E8F0] py-2.5 px-2 text-right font-mono text-[11px] leading-6 text-[#94A3B8] tabular-nums overflow-hidden';

                var ta = document.createElement('textarea');
                ta.rows = 7;
                ta.spellcheck = false;
                ta.className = 'w-full min-h-[176px] resize-y bg-white py-2.5 px-3 text-[13px] font-mono leading-6 text-[#141A21] focus:outline-none';
                ta.value = info.isBlank ? '' : (info.text || '');
                ta.placeholder = 'Masukkan teks hasil pembacaan OCR yang benar...';

                function syncLineNumbers() {
                    var count = Math.max(1, String(ta.value || '').split(/\r?\n/).length);
                    var nums = [];
                    for (var ln = 1; ln <= count; ln++) nums.push(String(ln));
                    gutter.textContent = nums.join('\n');
                }
                syncLineNumbers();
                ta.addEventListener('scroll', function () {
                    gutter.scrollTop = ta.scrollTop;
                });

                codeSurface.appendChild(gutter);
                codeSurface.appendChild(ta);

                // Attached typo suggestion ribbon cleanly docked at bottom of editorFrame
                var suggestRibbon = document.createElement('div');
                suggestRibbon.className = 'border-t border-[#E2E8F0] bg-[#F8FAFC] px-3 py-2 space-y-1.5';

                var suggestHead = document.createElement('div');
                suggestHead.className = 'flex items-center justify-between gap-2 text-[11px]';

                var suggestTitle = document.createElement('span');
                suggestTitle.className = 'font-medium text-[#5B6673]';
                suggestTitle.textContent = 'Pemeriksa ejaan kata (opsional)';

                var suggestCheckBtn = document.createElement('button');
                suggestCheckBtn.type = 'button';
                suggestCheckBtn.className = 'font-medium text-[#0B6E99] hover:underline cursor-pointer';
                suggestCheckBtn.textContent = 'Periksa ulang';

                suggestHead.appendChild(suggestTitle);
                suggestHead.appendChild(suggestCheckBtn);

                var suggestBody = document.createElement('div');
                suggestBody.className = 'flex flex-wrap items-center gap-1.5 text-[11px] text-[#5B6673]';

                suggestRibbon.appendChild(suggestHead);
                suggestRibbon.appendChild(suggestBody);

                editorFrame.appendChild(codeSurface);
                editorFrame.appendChild(suggestRibbon);

                var noteIn = document.createElement('input');
                noteIn.type = 'text';
                noteIn.maxLength = 255;
                noteIn.className = 'w-full rounded-lg border border-[#DCE1E7] bg-[#FAFBFC] px-3 py-1.5 text-xs text-[#141A21] placeholder-[#84909D] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0B6E99]/25 focus:border-[#0B6E99]';
                noteIn.placeholder = 'Catatan alasan perubahan (opsional, misal: rapikan COTON menjadi COTTON)';

                var errEl = document.createElement('p');
                errEl.className = 'hidden text-xs font-medium text-[#E04438]';

                var actionsRow = document.createElement('div');
                actionsRow.className = 'flex flex-wrap items-center justify-between gap-2 pt-1';

                var leftActs = document.createElement('div');
                leftActs.className = 'flex items-center gap-2';

                var saveBtn = document.createElement('button');
                saveBtn.type = 'button';
                saveBtn.className = 'px-3.5 py-1.5 rounded-lg bg-[#0B6E99] hover:bg-[#09597D] text-white text-xs font-semibold transition cursor-pointer disabled:opacity-50';
                saveBtn.textContent = 'Simpan perubahan';

                var cancelBtn = document.createElement('button');
                cancelBtn.type = 'button';
                cancelBtn.className = 'px-3 py-1.5 rounded-lg border border-[#DCE1E7] bg-white text-[#5B6673] hover:text-[#141A21] text-xs font-medium transition cursor-pointer';
                cancelBtn.textContent = 'Batal';
                cancelBtn.onclick = function () {
                    chooseEditingRefId = null;
                    if (typeof renderChooseMasterDetail === 'function') renderChooseMasterDetail();
                    else renderSlot(activeIdx);
                };

                leftActs.appendChild(saveBtn);
                leftActs.appendChild(cancelBtn);
                actionsRow.appendChild(leftActs);

                if (info.originalText !== null) {
                    var revBtn = document.createElement('button');
                    revBtn.type = 'button';
                    revBtn.className = 'text-xs font-medium text-[#5B6673] hover:text-[#E04438] hover:underline cursor-pointer disabled:opacity-50';
                    revBtn.textContent = 'Kembalikan ke teks asli';
                    revBtn.onclick = function () {
                        if (!window.confirm('Kembalikan teks OCR slot ini ke pembacaan asli model?')) return;
                        revBtn.disabled = true;
                        saveBtn.disabled = true;
                        errEl.classList.add('hidden');
                        revertChooseOcrEdit(ref, false).catch(function (err) {
                            revBtn.disabled = false;
                            saveBtn.disabled = false;
                            if (err && err.isCancelled) return;
                            errEl.textContent = (err && err.message) || 'Gagal mengembalikan teks.';
                            errEl.classList.remove('hidden');
                        });
                    };
                    actionsRow.appendChild(revBtn);
                }

                var acceptedSuggestions = [];
                var ignoredSuggestionKeys = {};
                var suggestSeq = 0;
                var suggestTimer = null;

                function reasonLabel(reason) {
                    if (reason === 'mixed_script') return 'campur aksara';
                    if (reason === 'catalog_vocab') return 'katalog';
                    return 'ejaan';
                }

                function renderSuggestResult(resp, isLoading) {
                    suggestBody.innerHTML = '';
                    if (isLoading) {
                        var loadingS = document.createElement('span');
                        loadingS.className = 'text-[11px] text-[#5B6673]';
                        loadingS.textContent = 'Memeriksa ejaan...';
                        suggestBody.appendChild(loadingS);
                        return;
                    }
                    if (!resp || resp.unavailable) {
                        var unavailS = document.createElement('span');
                        unavailS.className = 'text-[11px] text-[#84909D]';
                        unavailS.textContent = 'Pemeriksa ejaan offline — silakan edit manual.';
                        suggestBody.appendChild(unavailS);
                        return;
                    }

                    var data = resp.data || {};
                    var flags = Array.isArray(data.flags) ? data.flags : [];
                    var hasFlag = function (name) {
                        return flags.some(function (f) {
                            return f === name || (f && typeof f === 'object' && f.reason === name);
                        });
                    };
                    var allSugs = Array.isArray(data.suggestions) ? data.suggestions : [];

                    if (hasFlag('low_confidence')) {
                        var lowP = document.createElement('div');
                        lowP.className = 'w-full text-[11px] font-medium text-[#9A6700] bg-[#FFF8E6] border border-[#F0D999] rounded px-2 py-1';
                        lowP.textContent = 'Keyakinan OCR rendah pada beberapa baris — bandingkan teliti dengan foto di samping.';
                        suggestBody.appendChild(lowP);
                    }

                    var visibleSugs = allSugs.filter(function (s) {
                        var li = resolveSugLineIdx(s);
                        return !ignoredSuggestionKeys[String(li) + ':' + String(s.original)];
                    });

                    if (!visibleSugs.length) {
                        var emptyS = document.createElement('span');
                        emptyS.className = 'text-[11px] text-[#5B6673]';
                        emptyS.textContent = hasFlag('numeric_protected')
                            ? 'Ejaan bersih · Angka & kode ukuran dilindungi'
                            : 'Tidak ada saran perubahan ejaan';
                        suggestBody.appendChild(emptyS);
                        return;
                    }

                    visibleSugs.forEach(function (sug) {
                        var li = resolveSugLineIdx(sug);
                        var key = String(li) + ':' + String(sug.original);
                        var cands = Array.isArray(sug.candidates) ? sug.candidates : [];
                        var pillGroup = document.createElement('div');
                        pillGroup.className = 'inline-flex flex-wrap items-center gap-1 rounded-md border border-[#DCE1E7] bg-white px-2 py-1';

                        var loc = document.createElement('span');
                        loc.className = 'text-[10px] text-[#84909D] tabular-nums';
                        var scTag = (sug.script && sug.script !== 'latin') ? (' · ' + String(sug.script)) : '';
                        loc.textContent = 'B' + (li >= 0 ? (li + 1) : 1) + scTag;
                        pillGroup.appendChild(loc);

                        var origSpan = document.createElement('span');
                        origSpan.className = 'font-mono text-[11px] text-[#5B6673] line-through';
                        origSpan.textContent = sug.original;
                        pillGroup.appendChild(origSpan);

                        cands.forEach(function (candRaw) {
                            var candText = (candRaw && typeof candRaw === 'object') ? String(candRaw.text || '') : String(candRaw || '');
                            var candReason = (candRaw && typeof candRaw === 'object' && candRaw.reason) ? candRaw.reason : sug.reason;
                            if (!candText) return;
                            var cBtn = document.createElement('button');
                            cBtn.type = 'button';
                            cBtn.className = 'px-1.5 py-0.5 rounded bg-[#EFF7FB] hover:bg-[#0B6E99] text-[#0B6E99] hover:text-white font-mono text-[11px] font-semibold transition cursor-pointer';
                            cBtn.textContent = candText;
                            cBtn.title = 'Ganti "' + sug.original + '" dengan "' + candText + '" (' + reasonLabel(candReason) + ')';
                            cBtn.onclick = function () {
                                var updated = applyTypoSuggestionReplacement(ta.value, sug, candText);
                                if (updated !== ta.value) {
                                    ta.value = updated;
                                    syncLineNumbers();
                                    acceptedSuggestions.push({
                                        from: sug.original,
                                        to: candText,
                                        line_index: li,
                                        reason: candReason || 'edit_distance'
                                    });
                                    scheduleSuggestCheck(50);
                                }
                                ta.focus();
                            };
                            pillGroup.appendChild(cBtn);
                        });

                        var ignBtn = document.createElement('button');
                        ignBtn.type = 'button';
                        ignBtn.className = 'ml-0.5 text-[#84909D] hover:text-[#141A21] text-xs leading-none px-0.5 cursor-pointer';
                        ignBtn.textContent = '×';
                        ignBtn.title = 'Abaikan saran ini';
                        ignBtn.onclick = function () {
                            ignoredSuggestionKeys[key] = true;
                            renderSuggestResult(resp, false);
                        };
                        pillGroup.appendChild(ignBtn);

                        suggestBody.appendChild(pillGroup);
                    });
                }

                function runSuggestCheck() {
                    var txt = String(ta.value || '').trim();
                    if (!txt) {
                        renderSuggestResult({ unavailable: false, data: { suggestions: [], flags: [] } }, false);
                        return;
                    }
                    var mySeq = ++suggestSeq;
                    renderSuggestResult(null, true);
                    fetchChooseTypoSuggestions(ta.value, info.lineScores).then(function (resp) {
                        if (mySeq !== suggestSeq) return;
                        renderSuggestResult(resp, false);
                    });
                }

                function scheduleSuggestCheck(delayMs) {
                    if (suggestTimer) clearTimeout(suggestTimer);
                    suggestTimer = setTimeout(runSuggestCheck, delayMs);
                }

                suggestCheckBtn.onclick = function () {
                    ignoredSuggestionKeys = {};
                    scheduleSuggestCheck(0);
                };
                ta.addEventListener('input', function () {
                    syncLineNumbers();
                    scheduleSuggestCheck(450);
                });
                ta.addEventListener('keydown', function (ev) {
                    if ((ev.ctrlKey || ev.metaKey) && ev.key === 'Enter') {
                        ev.preventDefault();
                        saveBtn.click();
                    } else if (ev.key === 'Escape') {
                        ev.preventDefault();
                        cancelBtn.click();
                    }
                });
                scheduleSuggestCheck(60);

                saveBtn.onclick = function () {
                    var val = String(ta.value || '').trim();
                    if (!val) {
                        errEl.textContent = 'Teks OCR tidak boleh kosong.';
                        errEl.classList.remove('hidden');
                        return;
                    }
                    errEl.classList.add('hidden');
                    saveBtn.disabled = true;
                    saveBtn.textContent = 'Menyimpan...';
                    saveChooseOcrEdit(ref, ref.side || 'front', val, noteIn.value, false, acceptedSuggestions).catch(function (err) {
                        saveBtn.disabled = false;
                        saveBtn.textContent = 'Simpan perubahan';
                        if (err && err.isCancelled) return;
                        errEl.textContent = (err && err.message) || 'Gagal menyimpan koreksi.';
                        errEl.classList.remove('hidden');
                    });
                };

                editFormWrap.appendChild(wbBar);
                editFormWrap.appendChild(editorFrame);
                editFormWrap.appendChild(noteIn);
                editFormWrap.appendChild(errEl);
                editFormWrap.appendChild(actionsRow);
                metaText.textContent = metaParts.join(' / ');
                setTimeout(function () { if (ta.isConnected) ta.focus(); }, 30);
                return;
            }

            if (info.status === 'success' && info.isBlank) {
                metaParts.push('Kosong');
                metaText.className = 'text-[#5B6673] tabular-nums';
                copyBtn.classList.add('hidden');
                pre.className = 'text-xs italic text-[#5B6673]';
                pre.textContent = 'Label kosong (tidak ada teks terdeteksi).';
            } else if (info.status === 'success' && info.text.trim() !== '') {
                metaText.className = 'text-[#5B6673] tabular-nums';
                copyBtn.classList.remove('hidden');
                copyBtn.textContent = 'Salin';
                copyBtn.onclick = function () {
                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(info.text).then(function () {
                            copyBtn.textContent = 'Tersalin';
                            setTimeout(function () { if (copyBtn.isConnected) copyBtn.textContent = 'Salin'; }, 1500);
                        }).catch(function () {});
                    }
                };
                pre.className = 'text-xs font-mono text-[#141A21] whitespace-pre-wrap break-words max-h-40 overflow-y-auto leading-relaxed';
                renderSplitOcrWithBold(pre, info.text, info.boldLines);
                if (info.iconSummary) {
                    renderSplitIconStrip(pre, info.iconSummary);
                }
            } else if (info.status === 'failed') {
                metaParts.push('Gagal');
                metaText.className = 'text-[#E04438] font-medium tabular-nums';
                copyBtn.classList.add('hidden');
                pre.className = 'text-xs text-[#E04438]';
                pre.textContent = info.error ? ('OCR gagal: ' + info.error) : 'OCR gagal membaca teks pada label ini.';
            } else if (info.status === 'missing') {
                metaParts.push('Tidak ada data');
                metaText.className = 'text-[#5B6673] tabular-nums';
                copyBtn.classList.add('hidden');
                pre.className = 'text-xs italic text-[#5B6673]';
                pre.textContent = 'Belum ada hasil OCR tersimpan.';
            } else {
                metaParts.push('Memproses...');
                metaText.className = 'text-[#0B6E99] font-medium tabular-nums';
                copyBtn.classList.add('hidden');
                pre.className = 'text-xs italic text-[#0B6E99]';
                pre.textContent = 'OCR sedang diproses di latar belakang...';
            }

            if (info.editCount > 0 && info.editedByName) {
                auditFooter.classList.remove('hidden');
                var whoSpan = document.createElement('span');
                whoSpan.className = 'min-w-0 truncate';
                var whoText = 'Diedit oleh ' + info.editedByName;
                if (info.editedAt) whoText += ' · ' + formatChooseDate(info.editedAt);
                if (info.editNote) whoText += ' (' + info.editNote + ')';
                whoSpan.textContent = whoText;
                whoSpan.title = whoText;

                var footBtns = document.createElement('div');
                footBtns.className = 'inline-flex items-center gap-2.5 shrink-0';

                var histBtn = document.createElement('button');
                histBtn.type = 'button';
                histBtn.className = 'font-semibold text-[#0B6E99] hover:underline cursor-pointer tabular-nums';
                histBtn.textContent = 'Riwayat (' + info.editCount + ')';
                histBtn.onclick = function () {
                    var hiddenNow = historyBox.classList.contains('hidden');
                    if (hiddenNow) {
                        historyBox.classList.remove('hidden');
                        loadChooseOcrHistory(info.ocrId, historyBox);
                    } else {
                        historyBox.classList.add('hidden');
                    }
                };
                footBtns.appendChild(histBtn);

                if (info.originalText !== null) {
                    var quickRevBtn = document.createElement('button');
                    quickRevBtn.type = 'button';
                    quickRevBtn.className = 'font-medium text-[#5B6673] hover:text-[#E04438] hover:underline cursor-pointer';
                    quickRevBtn.textContent = 'Kembalikan asli';
                    quickRevBtn.onclick = function () {
                        if (!window.confirm('Kembalikan teks OCR slot ini ke pembacaan asli model?')) return;
                        quickRevBtn.disabled = true;
                        revertChooseOcrEdit(ref, false).catch(function (err) {
                            quickRevBtn.disabled = false;
                            if (err && err.isCancelled) return;
                            alert((err && err.message) || 'Gagal mengembalikan teks.');
                        });
                    };
                    footBtns.appendChild(quickRevBtn);
                }

                auditFooter.appendChild(whoSpan);
                auditFooter.appendChild(footBtns);
            }

            metaText.textContent = metaParts.join(' · ');
        }

        if (refs.length > 1) {
            var tabWrap = document.createElement('div');
            tabWrap.className = 'inline-flex items-center gap-1';
            refs.forEach(function (item, idx) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.textContent = item.label || ('Label ' + (idx + 1));
                btn.addEventListener('click', function () { renderSlot(idx); });
                tabBtns.push(btn);
                tabWrap.appendChild(btn);
            });
            leftSide.appendChild(tabWrap);
        }

        hdr.appendChild(leftSide);
        hdr.appendChild(rightSide);
        wrap.appendChild(hdr);
        wrap.appendChild(bodyWrap);

        renderSlot(activeIdx);
        return wrap;
    }

    function renderChooseSingleSheetStage(set, sheetNo) {
        var sh = set.sheets[sheetNo] || { front1: null, front2: null, back1: null, back2: null, rows: [] };

        if (set.expectedPerSheet === 1) {
            var soloRef = sh.front1 || sh.rows[0] || null;
            var soloEditing = !!(soloRef && chooseEditingRefId && soloRef.id === chooseEditingRefId);
            var soloPanel = document.createElement('div');
            soloPanel.className = 'rounded-xl border p-3 flex flex-col gap-2.5 ' +
                (soloEditing ? 'border-[#0B6E99]/45 bg-[#F8FAFC]' : 'border-[#DCE1E7] bg-[#F6F7F9]');
            soloPanel.innerHTML = '<div class="flex items-center justify-between"><span class="text-xs font-semibold text-[#5B6673]">' +
                (soloEditing ? 'Mode Proofreading — Foto & Teks Acuan' : 'Foto Acuan') + '</span></div>';

            var soloBody = document.createElement('div');
            soloBody.className = soloEditing ? 'grid grid-cols-1 lg:grid-cols-12 gap-3.5 items-start' : 'flex flex-col gap-2.5';

            var stage = document.createElement('div');
            stage.className = 'bg-[#1B2026] rounded-xl p-2.5' + (soloEditing ? ' lg:col-span-5' : '');
            stage.appendChild(createSpecimenSlotEl(soloRef, 'Acuan', '', soloEditing ? 'h-64 sm:h-80' : 'h-56 sm:h-64'));
            soloBody.appendChild(stage);

            var drawerEl = createChooseOcrDrawerEl({ refs: [{ label: 'Acuan', ref: soloRef }] });
            if (soloEditing) drawerEl.className += ' lg:col-span-7';
            soloBody.appendChild(drawerEl);

            soloPanel.appendChild(soloBody);
            chooseInspStage.appendChild(soloPanel);
            return;
        }

        var twoSide = document.createElement('div');
        twoSide.className = 'grid grid-cols-1 sm:grid-cols-2 gap-3';
        var isSplit = set.expectedPerSheet >= 4 || !!(sh.front2 || sh.back2);

        function buildSideCard(label, r1, r2) {
            var isCardEditing = !!(chooseEditingRefId && ((r1 && r1.id === chooseEditingRefId) || (r2 && r2.id === chooseEditingRefId)));
            var card = document.createElement('div');
            card.className = 'rounded-xl border p-3 flex flex-col gap-2.5 ' +
                (isCardEditing ? 'sm:col-span-2 border-[#0B6E99]/45 bg-[#F8FAFC]' : 'border-[#DCE1E7] bg-[#F6F7F9]');
            var readyCount = isSplit ? ((r1 ? 1 : 0) + (r2 ? 1 : 0)) : (r1 ? 1 : 0);
            var reqCount = isSplit ? 2 : 1;
            card.innerHTML =
                '<div class="flex items-center justify-between">' +
                '<span class="text-xs font-semibold text-[#141A21]">' + label + (isCardEditing ? ' — Mode Proofreading' : '') + '</span>' +
                '<span class="text-[11px] font-medium ' + (readyCount >= reqCount ? 'text-[#157F4D]' : 'text-[#B45309]') + ' tabular-nums">' + readyCount + '/' + reqCount + '</span>' +
                '</div>';

            var cardGrid = document.createElement('div');
            cardGrid.className = isCardEditing ? 'grid grid-cols-1 lg:grid-cols-12 gap-3.5 items-start' : 'flex flex-col gap-2.5';

            var stage = document.createElement('div');
            if (isCardEditing) {
                var activePhotoRef = (r2 && r2.id === chooseEditingRefId) ? r2 : r1;
                var activePhotoSlot = (r2 && r2.id === chooseEditingRefId && isSplit) ? '2' : (isSplit ? '1' : '');
                stage.className = 'bg-[#1B2026] rounded-xl p-2 lg:col-span-5';
                stage.appendChild(createSpecimenSlotEl(activePhotoRef, label, activePhotoSlot, 'h-64 sm:h-80'));
            } else {
                stage.className = 'bg-[#1B2026] rounded-xl p-2 grid ' + (isSplit ? 'grid-cols-2 gap-2' : 'grid-cols-1');
                stage.appendChild(createSpecimenSlotEl(r1, label, isSplit ? '1' : '', 'h-44 sm:h-52'));
                if (isSplit) {
                    stage.appendChild(createSpecimenSlotEl(r2, label, '2', 'h-44 sm:h-52'));
                }
            }
            cardGrid.appendChild(stage);

            var drawerOut;
            if (isSplit) {
                var info1 = extractChooseOcrInfo(r1);
                var info2 = extractChooseOcrInfo(r2);
                var defaultIdx = (r2 && chooseEditingRefId === r2.id)
                    ? 1
                    : ((r1 && chooseEditingRefId === r1.id)
                        ? 0
                        : ((info1 && info1.isBlank && info2 && !info2.isBlank && info2.text.trim() !== '') ? 1 : 0));
                drawerOut = createChooseOcrDrawerEl({
                    initialIndex: defaultIdx,
                    refs: [
                        { label: 'Label 1', ref: r1 },
                        { label: 'Label 2', ref: r2 }
                    ]
                });
            } else {
                drawerOut = createChooseOcrDrawerEl({
                    refs: [{ label: label, ref: r1 }]
                });
            }
            if (isCardEditing) drawerOut.className += ' lg:col-span-7';
            cardGrid.appendChild(drawerOut);
            card.appendChild(cardGrid);

            return card;
        }

        twoSide.appendChild(buildSideCard('Depan', sh.front1, sh.front2));
        twoSide.appendChild(buildSideCard('Belakang', sh.back1, sh.back2));

        // Quick Slot Switcher Bar saat Mode Proofreading aktif pada set multi-slot
        var editableSlots = [];
        [
            { label: isSplit ? 'Depan 1' : 'Depan', ref: sh.front1 },
            { label: 'Depan 2', ref: isSplit ? sh.front2 : null },
            { label: isSplit ? 'Belakang 1' : 'Belakang', ref: sh.back1 },
            { label: 'Belakang 2', ref: isSplit ? sh.back2 : null }
        ].forEach(function (it) {
            if (!it.ref) return;
            var inf = extractChooseOcrInfo(it.ref);
            if (inf && inf.ocrId && inf.status !== 'processing' && inf.status !== 'missing') {
                editableSlots.push({ label: it.label, ref: it.ref, isEdited: !!(inf.editCount > 0) });
            }
        });
        var editingInThisSheet = !!(chooseEditingRefId && editableSlots.some(function (it) { return it.ref.id === chooseEditingRefId; }));
        if (editingInThisSheet && editableSlots.length > 1) {
            var swBar = document.createElement('div');
            swBar.className = 'mb-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-[#0B6E99]/30 bg-[#EFF6FA] px-3 py-2';
            var swLeft = document.createElement('div');
            swLeft.className = 'flex flex-wrap items-center gap-1.5';
            var swLabel = document.createElement('span');
            swLabel.className = 'text-xs font-semibold text-[#141A21] mr-1';
            swLabel.textContent = 'Slot diedit:';
            swLeft.appendChild(swLabel);

            editableSlots.forEach(function (it) {
                var isAct = it.ref.id === chooseEditingRefId;
                var sb = document.createElement('button');
                sb.type = 'button';
                sb.className = 'px-2.5 py-1 rounded-lg text-[11px] font-semibold border transition cursor-pointer ' +
                    (isAct
                        ? 'bg-[#0B6E99] text-white border-[#0B6E99]'
                        : 'bg-white text-[#141A21] border-[#DCE1E7] hover:border-[#0B6E99]/40 hover:text-[#0B6E99]');
                sb.textContent = it.label + (it.isEdited ? ' ✓' : '');
                sb.onclick = function () {
                    chooseEditingRefId = it.ref.id;
                    renderChooseMasterDetail();
                };
                swLeft.appendChild(sb);
            });

            var doneBtn = document.createElement('button');
            doneBtn.type = 'button';
            doneBtn.className = 'text-[11px] font-semibold text-[#5B6673] hover:text-[#141A21] hover:underline cursor-pointer';
            doneBtn.textContent = 'Selesai edit';
            doneBtn.onclick = function () {
                chooseEditingRefId = null;
                renderChooseMasterDetail();
            };

            swBar.appendChild(swLeft);
            swBar.appendChild(doneBtn);
            chooseInspStage.appendChild(swBar);
        }

        chooseInspStage.appendChild(twoSide);
    }

    function renderChooseAllSheetsStage(set) {
        var list = document.createElement('div');
        list.className = 'flex flex-col gap-2.5 max-h-[420px] overflow-y-auto pr-0.5';

        for (var s = 1; s <= set.sheetCount; s++) {
            (function (sheetNo) {
                var sh = set.sheets[sheetNo] || { front1: null, front2: null, back1: null, back2: null, isComplete: false, rows: [] };
                var row = document.createElement('div');
                row.className = 'rounded-xl border border-[#DCE1E7] bg-[#F6F7F9] p-2.5 cursor-pointer hover:border-[#0B6E99]/50 transition';
                row.title = 'Klik untuk memperbesar Lembar ' + sheetNo;

                var ocrOkCount = (sh.rows || []).filter(function (r) { return chooseRowOcrStatus(r) === 'success'; }).length;
                var ocrTotalCount = (sh.rows || []).length;
                var ocrSummaryText = ocrTotalCount > 0
                    ? ('<span class="text-[11px] text-[#5B6673] tabular-nums">OCR ' + ocrOkCount + '/' + ocrTotalCount + '</span>')
                    : '';

                var head = document.createElement('div');
                head.className = 'flex items-center justify-between gap-2 mb-2';
                head.innerHTML =
                    '<div class="flex items-center gap-2">' +
                    '<span class="text-xs font-semibold text-[#141A21]">Lembar ' + sheetNo + '</span>' +
                    ocrSummaryText +
                    '</div>' +
                    '<div class="flex items-center gap-2">' +
                    '<span class="px-2 py-0.5 rounded-full text-[10px] font-semibold border ' +
                    (sh.isComplete ? 'bg-[#E9F7F0] text-[#157F4D] border-[#B7E4CD]' : 'bg-[#FEF3C7] text-[#B45309] border-[#FDE68A]') + '">' +
                    (sh.isComplete ? 'Lengkap' : 'Belum lengkap') + '</span>' +
                    '<span class="text-[11px] font-medium text-[#0B6E99]">Lihat detail</span>' +
                    '</div>';
                row.appendChild(head);

                var stage = document.createElement('div');
                stage.className = 'bg-[#1B2026] rounded-lg p-2 grid grid-cols-2 sm:grid-cols-4 gap-1.5';
                stage.appendChild(createSpecimenSlotEl(sh.front1, 'Depan', 'D1', 'h-24'));
                if (set.expectedPerSheet >= 4 || sh.front2) {
                    stage.appendChild(createSpecimenSlotEl(sh.front2, 'Depan', 'D2', 'h-24'));
                }
                stage.appendChild(createSpecimenSlotEl(sh.back1, 'Belakang', 'B1', 'h-24'));
                if (set.expectedPerSheet >= 4 || sh.back2) {
                    stage.appendChild(createSpecimenSlotEl(sh.back2, 'Belakang', 'B2', 'h-24'));
                }
                row.appendChild(stage);

                row.addEventListener('click', function () {
                    chooseInspActiveTab = String(sheetNo);
                    renderChooseInspector();
                });
                list.appendChild(row);
            })(s);
        }

        chooseInspStage.appendChild(list);
    }

    function toggleChoosePoolMembership(setKey, action, btn) {
        var token = getChooseToken();
        if (!token || !setKey) return;
        if (btn) btn.disabled = true;
        fetch('/api/references/active-pool', {
            method: 'POST',
            headers: {
                'Authorization': 'Bearer ' + token,
                'Content-Type': 'application/json',
                'Accept': 'application/json'
            },
            body: JSON.stringify({ action: action, set_key: setKey })
        }).then(function (res) {
            return res.json().catch(function () { return {}; }).then(function (d) {
                if (!res.ok) throw new Error((d && d.message) || 'Gagal memperbarui Pool Aktif');
                return d;
            });
        }).then(function () {
            return fetchChooseList(true);
        }).catch(function (err) {
            if (btn) btn.disabled = false;
            showChooseError((err && err.message) || 'Gagal memperbarui Pool Aktif.');
        });
    }

    function activateChooseSet(set, btn) {
        var token = getChooseToken();
        if (!token || !set || !set.allRows.length) return;
        var origLabel = btn ? btn.textContent : 'Gunakan Reference';
        if (btn) { btn.disabled = true; btn.textContent = 'Mengaktifkan...'; }

        var sheet1 = set.sheets[1] || {};
        var firstFront = sheet1.front1 || sheet1.front2 || set.allRows[0];
        var firstBack = sheet1.back1 || sheet1.back2 || firstFront;
        var ids = set.allRows.map(function (r) { return r.id; });
        var actKey = set.templateSetKey || set.sessionKey || null;

        var actCall = set.templateSetKey
            ? fetch('/api/references/activate', {
                method: 'POST',
                headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json', 'Accept': 'application/json' },
                body: JSON.stringify({ template_set_key: set.templateSetKey })
            }).then(function (r) {
                if (!r.ok) return r.json().then(function (d) { throw new Error((d && d.message) || 'Gagal mengaktifkan set'); });
                return r.json();
            })
            : (actKey
                ? fetch('/api/references/activate', {
                    method: 'POST',
                    headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ session_key: actKey })
                }).then(function (r) {
                    if (!r.ok) return r.json().then(function (d) { throw new Error((d && d.message) || 'Gagal mengaktifkan acuan'); });
                    return r.json();
                })
                : activateReferences(ids, token));

        actCall.then(function () {
            try { sessionStorage.setItem('last_reference_id', String(firstFront.id)); } catch (e) { }
            try { sessionStorage.setItem('last_reference_id_back', String(firstBack.id)); } catch (e) { }
            try { sessionStorage.setItem('last_reference_set_key', String(set.templateSetKey || '')); } catch (e) { }
            var dst = '/check?ref=' + encodeURIComponent(firstFront.id) + '&ref_back=' + encodeURIComponent(firstBack.id);
            if (set.templateSetKey) dst += '&set=' + encodeURIComponent(set.templateSetKey);
            window.location.href = dst;
        }).catch(function (err) {
            if (btn) { btn.disabled = false; btn.textContent = origLabel; }
            showChooseError((err && err.message) || 'Gagal mengaktifkan acuan. Coba lagi.');
        });
    }

    function promptDeleteChooseSet(set) {
        if (!set || !set.allRows.length) return;
        var files = [];
        for (var s = 1; s <= set.sheetCount; s++) {
            var sh = set.sheets[s];
            if (!sh) continue;
            var prefix = set.sheetCount > 1 ? ('L' + s + ' · ') : '';
            if (sh.front1) files.push({ label: prefix + 'Depan 1', name: sh.front1.filename || '-' });
            if (sh.front2) files.push({ label: prefix + 'Depan 2', name: sh.front2.filename || '-' });
            if (sh.back1) files.push({ label: prefix + 'Belakang 1', name: sh.back1.filename || '-' });
            if (sh.back2) files.push({ label: prefix + 'Belakang 2', name: sh.back2.filename || '-' });
            if (!sh.front1 && !sh.front2 && !sh.back1 && !sh.back2 && sh.rows.length) {
                sh.rows.forEach(function (r) { files.push({ label: prefix + 'File', name: r.filename || '-' }); });
            }
        }
        var urls = [];
        var delKey = set.templateSetKey || set.sessionKey || '';
        if (delKey) {
            urls.push('/api/references/session/' + encodeURIComponent(delKey));
        } else {
            set.allRows.forEach(function (r) {
                urls.push('/api/references/' + encodeURIComponent(r.id));
            });
        }
        openDeleteModal({ files: files, urls: urls });
    }

    // ===== Delete card Choose: popup konfirmasi + hapus DB & daftar =====
    function openDeleteModal(target) {
        deleteTarget = target || null;
        if (!deleteModal || !deleteTarget) return;
        if (deleteModalFiles) {
            deleteModalFiles.innerHTML = '';
            (deleteTarget.files || []).forEach(function (fl) {
                var li = document.createElement('li');
                li.className = 'flex items-center gap-2 bg-white border border-[#6C757D]/20 rounded-lg px-3 py-2 min-w-0';
                var lab = document.createElement('span');
                lab.className = 'shrink-0 px-2 py-0.5 rounded-full text-[10px] font-bold border bg-[#E9ECEF] text-[#6C757D] border-[#6C757D]/30';
                lab.textContent = fl.label || 'File';
                var nm = document.createElement('span');
                nm.className = 'text-[11px] text-[#212529] truncate';
                nm.textContent = fl.name || '-';
                nm.title = fl.name || '-';
                li.appendChild(lab);
                li.appendChild(nm);
                deleteModalFiles.appendChild(li);
            });
        }
        if (deleteModalError) { deleteModalError.textContent = ''; deleteModalError.classList.add('hidden'); }
        setDeleteBusy(false);
        deleteModal.classList.remove('hidden');
        try { if (deleteModalCancel) deleteModalCancel.focus(); } catch (e) { }
    }

    function closeDeleteModal() {
        if (deleteBusy) return;
        deleteTarget = null;
        if (deleteModal) deleteModal.classList.add('hidden');
    }

    // ===== Nama reference label: popup form (STAGE-B fungsional) =====
    // Alur: Simpan 2 Label -> openRefnameModal -> confirmRefnameModal(name)
    // -> dualSaveBoth(name) -> 2x POST /api/references + field `name`.
    // Nama tersimpan di kolom references.name (1 UPDATE per sisi, tanpa query tambahan)
    // + diteruskan ke library FastAPI sebagai ref_library.name.
    function openRefnameModal() {
        if (!refnameModal) return;
        refnameRenameTarget = null;
        if (refnameModalTitle) refnameModalTitle.textContent = 'Beri Nama Reference Label';
        if (refnameConfirm) refnameConfirm.textContent = 'Simpan Label';
        // Jangan reset bila user baru saja mengetik lalu modal dibuka ulang karena validasi gagal.
        if (pendingRefName && refnameInput && !refnameInput.value) { refnameInput.value = pendingRefName; }
        else if (!pendingRefName && refnameInput) { /* biarkan nilai terakhir bila ada */ }
        if (refnameError) { refnameError.textContent = ''; refnameError.classList.add('hidden'); }
        validateRefname();
        refnameModal.classList.remove('hidden');
        try { if (refnameInput) refnameInput.focus(); } catch (e) { }
    }

    function openRenameChooseModal(set) {
        if (!refnameModal || !set || !set.allRows || !set.allRows.length) return;
        var reprId = set.allRows[0].id;
        refnameRenameTarget = { id: reprId, key: set.key, title: set.title || '', matchKeywords: set.matchKeywords || '' };
        if (refnameModalTitle) refnameModalTitle.textContent = 'Ubah Nama & Kata Kunci Reference';
        if (refnameConfirm) refnameConfirm.textContent = 'Simpan Perubahan';
        if (refnameInput) refnameInput.value = set.title || '';
        if (refnameKeywordsWrap) refnameKeywordsWrap.classList.remove('hidden');
        if (refnameKeywordsInput) refnameKeywordsInput.value = set.matchKeywords || '';
        if (refnameError) { refnameError.textContent = ''; refnameError.classList.add('hidden'); }
        validateRefname();
        refnameModal.classList.remove('hidden');
        try {
            if (refnameInput) {
                refnameInput.focus();
                refnameInput.select();
            }
        } catch (e) { }
    }

    function closeRefnameModal() {
        if (refnameRenameBusy) return;
        var wasRename = !!refnameRenameTarget;
        refnameRenameTarget = null;
        if (refnameModalTitle) refnameModalTitle.textContent = 'Beri Nama Reference Label';
        if (refnameConfirm) refnameConfirm.textContent = 'Simpan Label';
        if (refnameKeywordsWrap) refnameKeywordsWrap.classList.add('hidden');
        if (refnameKeywordsInput) refnameKeywordsInput.value = '';
        if (refnameModal) refnameModal.classList.add('hidden');
        try {
            if (wasRename && chooseInspRenameBtn) chooseInspRenameBtn.focus();
            else if (dualSaveBtnEl) dualSaveBtnEl.focus();
        } catch (e) { }
    }

    function validateRefname() {
        var v = refnameInput ? refnameInput.value.trim() : '';
        var ok = v.length >= REFNAME_MIN_LEN && v.length <= REFNAME_MAX_LEN;
        if (refnameConfirm) refnameConfirm.disabled = !ok || refnameRenameBusy;
        if (ok && refnameError) { refnameError.textContent = ''; refnameError.classList.add('hidden'); }
        return ok;
    }

    function confirmRefnameModal() {
        if (refnameRenameBusy) return;
        var v = refnameInput ? refnameInput.value.trim() : '';
        if (v.length < REFNAME_MIN_LEN) {
            if (refnameError) { refnameError.textContent = 'Nama minimal ' + REFNAME_MIN_LEN + ' karakter.'; refnameError.classList.remove('hidden'); }
            try { if (refnameInput) refnameInput.focus(); } catch (e) { }
            return;
        }
        if (v.length > REFNAME_MAX_LEN) {
            if (refnameError) { refnameError.textContent = 'Nama maksimal ' + REFNAME_MAX_LEN + ' karakter.'; refnameError.classList.remove('hidden'); }
            try { if (refnameInput) refnameInput.focus(); } catch (e) { }
            return;
        }

        if (refnameRenameTarget && refnameRenameTarget.id) {
            var token = getChooseToken();
            if (!token) {
                if (refnameError) { refnameError.textContent = 'Sesi telah berakhir. Silakan login kembali.'; refnameError.classList.remove('hidden'); }
                return;
            }
            refnameRenameBusy = true;
            if (refnameConfirm) { refnameConfirm.disabled = true; refnameConfirm.textContent = 'Menyimpan...'; }
            if (refnameCancel) refnameCancel.disabled = true;
            if (refnameError) { refnameError.textContent = ''; refnameError.classList.add('hidden'); }

            var kwVal = refnameKeywordsInput ? refnameKeywordsInput.value.trim() : '';
            fetch('/api/references/' + encodeURIComponent(refnameRenameTarget.id), {
                method: 'PATCH',
                headers: {
                    'Authorization': 'Bearer ' + token,
                    'Content-Type': 'application/json',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({
                    name: v,
                    match_keywords: kwVal !== '' ? kwVal : null,
                    apply_to_set: true
                })
            }).then(function (res) {
                if (res.status === 401) {
                    try { sessionStorage.removeItem('label_inspection_token'); } catch (e) { }
                    throw new Error('Sesi telah berakhir. Silakan login kembali.');
                }
                return res.json().catch(function () { return {}; }).then(function (d) {
                    if (!res.ok) throw new Error((d && d.message) || ('Gagal mengubah nama (HTTP ' + res.status + ')'));
                    return d;
                });
            }).then(function () {
                refnameRenameBusy = false;
                if (refnameCancel) refnameCancel.disabled = false;
                closeRefnameModal();
                fetchChooseList(true);
            }).catch(function (err) {
                refnameRenameBusy = false;
                if (refnameCancel) refnameCancel.disabled = false;
                if (refnameConfirm) { refnameConfirm.disabled = false; refnameConfirm.textContent = 'Simpan Perubahan'; }
                if (refnameError) {
                    refnameError.textContent = (err && err.message) || 'Gagal mengubah nama reference.';
                    refnameError.classList.remove('hidden');
                }
            });
            return;
        }

        pendingRefName = v;
        // Fungsional: tutup popup lalu langsung simpan 2 sisi dengan nama ini.
        // dualSaveBoth memvalidasi ulang + menampilkan error server bila 422.
        closeRefnameModal();
        try { dualSaveBoth(pendingRefName); } catch (e) {
            if (refnameError) { refnameError.textContent = 'Gagal menyimpan. Coba lagi.'; refnameError.classList.remove('hidden'); }
            openRefnameModal();
        }
    }

    function setDeleteBusy(busy) {
        deleteBusy = !!busy;
        if (deleteModalConfirm) {
            deleteModalConfirm.disabled = deleteBusy;
            deleteModalConfirm.textContent = deleteBusy ? 'Menghapus...' : 'Ya, Hapus';
        }
        if (deleteModalCancel) deleteModalCancel.disabled = deleteBusy;
    }

    function showDeleteError(msg) {
        if (!deleteModalError) return;
        deleteModalError.textContent = msg || 'Gagal menghapus. Coba lagi.';
        deleteModalError.classList.remove('hidden');
    }

    function deleteOne(url, token) {
        return fetch(url, {
            method: 'DELETE',
            headers: { 'Authorization': 'Bearer ' + token, 'Accept': 'application/json' }
        }).then(function (res) {
            if (res.ok) return res.json().catch(function () { return {}; });
            return res.json().then(function (d) {
                var err = new Error((d && d.message) || ('Gagal menghapus (HTTP ' + res.status + ')'));
                err.status = res.status;
                err.code = d && d.error ? d.error : '';
                err.data = d && d.data ? d.data : null;
                throw err;
            }, function () {
                var err2 = new Error('Gagal menghapus (HTTP ' + res.status + ')');
                err2.status = res.status;
                throw err2;
            });
        });
    }

    function confirmDeleteModal() {
        if (!deleteTarget || deleteBusy) return;
        var token = getChooseToken();
        if (!token) { showDeleteError('Sesi telah berakhir. Silakan login kembali.'); return; }
        var urls = deleteTarget.urls || [];
        if (!urls.length) { showDeleteError('Target hapus tidak valid.'); return; }
        // Retry paksa setelah 409 recently_used: tambahkan ?force=1.
        if (deleteTarget.force) {
            urls = urls.map(function (u) { return u + (u.indexOf('?') === -1 ? '?force=1' : '&force=1'); });
        }
        setDeleteBusy(true);
        if (deleteModalError) deleteModalError.classList.add('hidden');
        // Hapus berurutan (FRONT lalu BACK / 1 sesi): berhenti di kegagalan pertama agar tak yatim.
        var chain = Promise.resolve();
        urls.forEach(function (u) { chain = chain.then(function () { return deleteOne(u, token); }); });
        chain.then(function () {
            setDeleteBusy(false);
            if (deleteModalConfirm) deleteModalConfirm.textContent = 'Ya, Hapus';
            if (deleteTarget) deleteTarget.force = false;
            if (deleteModal) deleteModal.classList.add('hidden');
            deleteTarget = null;
            chooseSelectedSetKey = null;
            try { fetchChooseList(); } catch (e) { } // refresh daftar dari server (hitungan akurat)
        }).catch(function (err) {
            setDeleteBusy(false);
            if (err && err.code === 'recently_used') {
                // Check baru saja memakai acuan (<10 mnt): tawarkan hapus paksa, jangan tutup modal.
                var info = '';
                try {
                    if (err.data && err.data.batch_code) info = ' (' + err.data.batch_code + ')';
                } catch (e) { }
                showDeleteError((err.message || 'Check baru saja memakai acuan ini') + info + ' — tekan Tetap hapus untuk lanjut, riwayat Check tetap tersimpan.');
                if (deleteModalConfirm) deleteModalConfirm.textContent = 'Tetap hapus';
                if (deleteTarget) deleteTarget.force = true;
                return;
            }
            if (deleteModalConfirm) deleteModalConfirm.textContent = 'Ya, Hapus';
            if (deleteTarget) deleteTarget.force = false;
            showDeleteError((err && err.message) || 'Gagal menghapus. Coba lagi.');
        });
    }

    // Aktivasi acuan (flag active): redirect HANYA bila sukses agar Check tak salah acuan.
    function activateReferences(ids, token) {
        return fetch('/api/references/activate', {
            method: 'POST',
            headers: { 'Authorization': 'Bearer ' + token, 'Content-Type': 'application/json', 'Accept': 'application/json' },
            body: JSON.stringify({ ids: ids })
        }).then(function (res) {
            if (res.status === 401) {
                try { sessionStorage.removeItem('label_inspection_token'); } catch (e) { }
                throw new Error('Sesi telah berakhir. Silakan login kembali.');
            }
            if (!res.ok) return res.json().then(function (d) { throw new Error((d && d.message) || 'Gagal mengaktifkan acuan'); });
            return res.json();
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (!window.App) return;

        App.protectPage();
        App.initLogout();

        videoEl = document.getElementById('camera-preview');
        cameraCard = document.getElementById('camera-card');
        statusBox = document.getElementById('camera-status');
        startBtn = document.getElementById('start-scan-btn');
        stopBtn = document.getElementById('stop-scan-btn');
        cameraLabelEl = document.getElementById('camera-label');
        cameraSelectEl = document.getElementById('camera-select');
        cameraResBadgeEl = document.getElementById('camera-res-badge');

        templateStep = document.getElementById('template-step');
        scanStep = document.getElementById('scan-step');
        templateGrid = document.getElementById('template-grid');
        continueBtn = document.getElementById('continue-btn');
        stepIndicator = document.getElementById('step-indicator');
        templateInfoEl = document.getElementById('template-info');
        changeTemplateBtn = document.getElementById('change-template-btn');

        menuStep = document.getElementById('reference-menu-step');
        chooseBtn = document.getElementById('btn-choose-reference');
        createNewBtn = document.getElementById('btn-create-new-reference');
        backToMenuBtn = document.getElementById('back-to-menu-from-template');
        refDraftBannerEl = document.getElementById('ref-draft-recovery-banner');
        refDraftInfoEl = document.getElementById('ref-draft-recovery-info');
        refDraftRestoreBtnEl = document.getElementById('ref-draft-restore-btn');
        refDraftDiscardBtnEl = document.getElementById('ref-draft-discard-btn');
        refDraftStatusPillEl = document.getElementById('ref-draft-status-pill');
        if (refDraftRestoreBtnEl) refDraftRestoreBtnEl.addEventListener('click', dualRestoreDraft);
        if (refDraftDiscardBtnEl) refDraftDiscardBtnEl.addEventListener('click', function () {
            refClearSavedDraft();
        });

        choosePanel = document.getElementById('choose-panel');
        chooseSearch = document.getElementById('choose-search');
        chooseRefreshBtn = document.getElementById('choose-refresh-btn');
        chooseRefreshIcon = document.getElementById('choose-refresh-icon');
        chooseWorkspace = document.getElementById('choose-workspace');
        chooseList = document.getElementById('choose-list');
        chooseSetCount = document.getElementById('choose-set-count');
        chooseInspectorPane = document.getElementById('choose-inspector-pane');
        chooseInspectorEmpty = document.getElementById('choose-inspector-empty');
        chooseInspectorBody = document.getElementById('choose-inspector-body');
        chooseInspTitle = document.getElementById('choose-insp-title');
        chooseInspMeta = document.getElementById('choose-insp-meta');
        chooseInspStatus = document.getElementById('choose-insp-status');
        chooseInspSheetTabs = document.getElementById('choose-insp-sheet-tabs');
        chooseInspStage = document.getElementById('choose-insp-stage');
        chooseInspNote = document.getElementById('choose-insp-note');
        chooseInspUseBtn = document.getElementById('choose-insp-use-btn');
        chooseInspPoolBtn = document.getElementById('choose-insp-pool-btn');
        chooseInspEditOcrBtn = document.getElementById('choose-insp-edit-ocr-btn');
        chooseInspRenameBtn = document.getElementById('choose-insp-rename-btn');
        chooseInspDeleteBtn = document.getElementById('choose-insp-delete-btn');
        choosePoolBar = document.getElementById('choose-pool-bar');
        choosePoolSummary = document.getElementById('choose-pool-summary');
        chooseLoading = document.getElementById('choose-loading');
        chooseError = document.getElementById('choose-error');
        chooseEmpty = document.getElementById('choose-empty');
        choosePrev = document.getElementById('choose-prev');
        chooseNext = document.getElementById('choose-next');
        choosePageInfo = document.getElementById('choose-page-info');
        chooseBackBtn = document.getElementById('back-to-menu-from-choose');
        deleteModal = document.getElementById('delete-modal');
        deleteModalFiles = document.getElementById('delete-modal-files');
        deleteModalError = document.getElementById('delete-modal-error');
        deleteModalCancel = document.getElementById('delete-modal-cancel');
        deleteModalConfirm = document.getElementById('delete-modal-confirm');
        deleteModalBackdrop = document.getElementById('delete-modal-backdrop');
        if (deleteModalCancel) deleteModalCancel.addEventListener('click', closeDeleteModal);
        if (deleteModalBackdrop) deleteModalBackdrop.addEventListener('click', closeDeleteModal);
        if (deleteModalConfirm) deleteModalConfirm.addEventListener('click', confirmDeleteModal);
        // Popup nama reference label (STAGE-B: fungsional, confirm -> dualSaveBoth)
        refnameModal = document.getElementById('refname-modal');
        refnameModalTitle = document.getElementById('refname-modal-title');
        refnameInput = document.getElementById('refname-input');
        refnameKeywordsWrap = document.getElementById('refname-keywords-wrap');
        refnameKeywordsInput = document.getElementById('refname-keywords-input');
        refnameError = document.getElementById('refname-error');
        refnameCancel = document.getElementById('refname-cancel');
        refnameConfirm = document.getElementById('refname-confirm');
        refnameBackdrop = document.getElementById('refname-modal-backdrop');
        if (refnameCancel) refnameCancel.addEventListener('click', closeRefnameModal);
        if (refnameBackdrop) refnameBackdrop.addEventListener('click', closeRefnameModal);
        if (refnameConfirm) refnameConfirm.addEventListener('click', confirmRefnameModal);
        if (refnameInput) {
            refnameInput.addEventListener('input', validateRefname);
            refnameInput.addEventListener('keydown', function (ev) {
                if (ev.key === 'Enter') { ev.preventDefault(); confirmRefnameModal(); }
            });
        }
        document.addEventListener('keydown', function (ev) {
            if ((ev.key === 'Escape' || ev.key === 'Esc') && deleteModal && !deleteModal.classList.contains('hidden')) closeDeleteModal();
            if ((ev.key === 'Escape' || ev.key === 'Esc') && refnameModal && !refnameModal.classList.contains('hidden')) closeRefnameModal();
        });

        dualCacheElements();
        if (startBtn) startBtn.addEventListener('click', function () { startCamera(); try { dualApplyStageToCamera(); } catch (e) { } });
        if (stopBtn) stopBtn.addEventListener('click', stopCamera);
        window.addEventListener('pagehide', function () { try { stopCamera(); } catch (e) { } try { dualHideBackLoading(); } catch (e) { } });

        renderTemplates();

        var saved = loadSelection();
        if (saved) {
            onTemplateSelect(saved);
        }

        if (continueBtn) continueBtn.addEventListener('click', goToScanStep);
        if (changeTemplateBtn) changeTemplateBtn.addEventListener('click', goToSelectStep);

        if (createNewBtn) createNewBtn.addEventListener('click', goToScanStep);
        var backToMenuFromScanBtn = document.getElementById('back-to-menu-from-scan');
        if (backToMenuFromScanBtn) backToMenuFromScanBtn.addEventListener('click', backToMenuFromScan);
        // Jalur B: Choose Label Reference — daftar + pakai tanpa scan ulang
        if (chooseBtn) chooseBtn.addEventListener('click', openChoosePanel);
        if (chooseRefreshBtn) chooseRefreshBtn.addEventListener('click', refreshChooseList);
        if (backToMenuBtn) backToMenuBtn.addEventListener('click', showReferenceMenu);
        if (chooseBackBtn) chooseBackBtn.addEventListener('click', showReferenceMenu);
        if (chooseSearch) chooseSearch.addEventListener('input', function () {
            stopChoosePolling();
            clearTimeout(chooseSearchTimer);
            chooseSearchTimer = setTimeout(function () {
                chooseQ = chooseSearch.value.trim();
                choosePage = 1;
                fetchChooseList(false, true);
            }, 400);
        });
        if (choosePrev) choosePrev.addEventListener('click', function () {
            stopChoosePolling();
            if (choosePage > 1) { choosePage -= 1; fetchChooseList(); }
        });
        if (chooseNext) chooseNext.addEventListener('click', function () {
            stopChoosePolling();
            if (choosePage < chooseTotalPages) { choosePage += 1; fetchChooseList(); }
        });

        initGuideElements();

        // FIX-GUIDE-SLIDER: sync label + persist + redraw (input debounce + change immediate untuk keyboard)
        if (guideRange) {
            guideRange.value = loadGuideSize();
            if (guideValue) guideValue.textContent = guideRange.value + '%';
            var _guideSliderRedraw = function () {
                if (guideValue) guideValue.textContent = guideRange.value + '%';
                var _v = parseInt(guideRange.value, 10);
                if (_v >= GUIDE_MIN_SIZE && _v <= GUIDE_MAX_SIZE) persistGuideSize(_v);
                clearTimeout(guideResizeTimer);
                guideResizeTimer = setTimeout(drawGuide, 150);
                try { drawGuide(); } catch (e) { }
            };
            guideRange.addEventListener('input', function () {
                if (guideValue) guideValue.textContent = guideRange.value + '%';
                var _v2 = parseInt(guideRange.value, 10);
                if (_v2 >= GUIDE_MIN_SIZE && _v2 <= GUIDE_MAX_SIZE) persistGuideSize(_v2);
                // FIX-GUIDE-SLIDER (CP-073): gambar langsung tiap input agar smooth saat drag;
                // debounce di bawah sebagai trailing guarantee bila event datang beruntun.
                try { drawGuide(); } catch (e) { }
                clearTimeout(guideResizeTimer);
                guideResizeTimer = setTimeout(drawGuide, 150);
            });
            guideRange.addEventListener('change', _guideSliderRedraw);
        }

        videoEl.addEventListener('loadedmetadata', function () {
            drawGuide();
            updateCameraResolutionBadge();
        });
        videoEl.addEventListener('canplay', function () {
            drawGuide();
            updateCameraResolutionBadge();
        });

        if (cameraSelectEl) {
            cameraSelectEl.addEventListener('change', function () {
                var selectedId = this.value;
                if (!selectedId) return;
                try { localStorage.setItem(CAMERA_STORAGE_KEY, selectedId); } catch (e) { }
                if (activeStream) {
                    activeStream.getTracks().forEach(function (track) { track.stop(); });
                    activeStream = null;
                    startCamera(selectedId);
                }
            });
        }

        if (navigator.mediaDevices && navigator.mediaDevices.addEventListener) {
            navigator.mediaDevices.addEventListener('devicechange', function () {
                var savedId = null;
                try { savedId = localStorage.getItem(CAMERA_STORAGE_KEY); } catch (e) { }
                populateCameraSelect(savedId);
            });
        }
        populateCameraSelect();
        window.addEventListener('resize', onGuideResize);
        window.addEventListener('orientationchange', onGuideResize);

        captureBtn = document.getElementById('capture-btn');
        captureFeedbackEl = document.getElementById('capture-feedback');
        captureFlashEl = document.getElementById('capture-flash');

        if (captureBtn) { try { captureBtn.removeEventListener('click', onCaptureClick); } catch (e) { } captureBtn.addEventListener('click', dualOnCaptureClick); }

        scanHeader = document.getElementById('scan-header');
        resultCard = document.getElementById('result-card');
        resultImage = document.getElementById('result-image');
        resultInfoTemplate = document.getElementById('result-info-template');
        resultInfoSize = document.getElementById('result-info-size');
        resultInfoTime = document.getElementById('result-info-time');
        resultInfoFilename = document.getElementById('result-info-filename');
        resultInfoResolution = document.getElementById('result-info-resolution');
        resultInfoFilesize = document.getElementById('result-info-filesize');
        saveCaptureBtn = document.getElementById('save-capture-btn');
        retakeBtn = document.getElementById('retake-btn');
        resultFeedbackEl = document.getElementById('result-feedback');
        saveBtnIcon = document.getElementById('save-btn-icon');
        saveBtnText = document.getElementById('save-btn-text');
        resultHelpText = document.getElementById('result-help-text');
        loadingOverlay = document.getElementById('loading-overlay');
        loadingText = document.getElementById('loading-text');
        successOverlay = document.getElementById('success-overlay');
        backToScanBtn = document.getElementById('back-to-scan-btn');

        if (saveCaptureBtn) {
            saveCaptureBtn.addEventListener('click', onSaveCapture);
            saveCaptureBtn.disabled = true;
        }
        if (retakeBtn) retakeBtn.addEventListener('click', retakeCapture);
        if (dualRetakeFrontEl) dualRetakeFrontEl.addEventListener('click', function () { dualRetake('front'); });
        if (dualRetakeFront2El) dualRetakeFront2El.addEventListener('click', function () { dualRetake('front'); });
        if (dualRetakeBack2El) dualRetakeBack2El.addEventListener('click', function () { dualRetake('back'); });
        if (dualRetakeBackEl) dualRetakeBackEl.addEventListener('click', function () { dualRetake('back'); });
        if (dualNextToBackEl) dualNextToBackEl.addEventListener('click', dualGoToBack);
        if (typeof dualNextToResultEl !== 'undefined' && dualNextToResultEl) dualNextToResultEl.addEventListener('click', dualGoToResult);
        // Manual rotate + Proses OCR eksplisit (default horizontal, tanpa auto-OCR).
        try { dualCacheRotateElements(); } catch (e) { }
        if (dualRotateFrontLeftEl) dualRotateFrontLeftEl.addEventListener('click', function () { dualRotateSide('front', -90); });
        if (dualRotateFrontRightEl) dualRotateFrontRightEl.addEventListener('click', function () { dualRotateSide('front', 90); });
        if (dualProcessFrontEl) dualProcessFrontEl.addEventListener('click', function () { dualProcessSide('front'); });
        if (dualRotateBackLeftEl) dualRotateBackLeftEl.addEventListener('click', function () { dualRotateSide('back', -90); });
        if (dualRotateBackRightEl) dualRotateBackRightEl.addEventListener('click', function () { dualRotateSide('back', 90); });
        if (dualProcessBackEl) dualProcessBackEl.addEventListener('click', function () { dualProcessSide('back'); });
        if (dualProcessAllBtnEl) dualProcessAllBtnEl.addEventListener('click', dualProcessAll);
        if (dualRotateResFrontLeftEl) dualRotateResFrontLeftEl.addEventListener('click', function () { dualRotateSide('front', -90); });
        if (dualRotateResFrontRightEl) dualRotateResFrontRightEl.addEventListener('click', function () { dualRotateSide('front', 90); });
        if (dualReprocessFrontEl) dualReprocessFrontEl.addEventListener('click', function () { dualProcessSide('front'); });
        if (dualRotateResBackLeftEl) dualRotateResBackLeftEl.addEventListener('click', function () { dualRotateSide('back', -90); });
        if (dualRotateResBackRightEl) dualRotateResBackRightEl.addEventListener('click', function () { dualRotateSide('back', 90); });
        if (dualReprocessBackEl) dualReprocessBackEl.addEventListener('click', function () { dualProcessSide('back'); });
        if (resultRotateLeftEl) resultRotateLeftEl.addEventListener('click', function () { singleRotate(-90); });
        if (resultRotateRightEl) resultRotateRightEl.addEventListener('click', function () { singleRotate(90); });
        if (resultProcessOcrEl) resultProcessOcrEl.addEventListener('click', function () { singleProcessOcr(); });
        if (frontTab1El) frontTab1El.addEventListener('click', function () { setSplitTab('front', 1); });
        if (frontTab2El) frontTab2El.addEventListener('click', function () { setSplitTab('front', 2); });
        if (backTab1El) backTab1El.addEventListener('click', function () { setSplitTab('back', 1); });
        if (backTab2El) backTab2El.addEventListener('click', function () { setSplitTab('back', 2); });
        // FIX-OCR-COLLAPSE (CP-074) — wiring dropdown Lihat teks/Sembunyikan (null-safe, sekali saja).
        try { dualOcrToggleWire(); } catch (e) { }
        try { dualUpdateDegLabels(); singleUpdateRotateUI(); } catch (e) { }
        try { setSplitTab('front', 1); setSplitTab('back', 1); } catch (e) { }
        // STAGE-B: Simpan 2 Label membuka popup nama dulu; confirm memanggil dualSaveBoth(name).
        if (dualSaveBtnEl) dualSaveBtnEl.addEventListener('click', openRefnameModal);
        if (dualPrevSheetBtnEl) dualPrevSheetBtnEl.addEventListener('click', function () {
            if (dualCurrentSheet > 1) dualSwitchSheet(dualCurrentSheet - 1);
        });
        if (dualNextSheetBtnEl) dualNextSheetBtnEl.addEventListener('click', function () {
            if (dualCurrentSheet < dualSheetCount) dualSwitchSheet(dualCurrentSheet + 1);
        });
        (function wireSheetCountButtons() {
            var btns = document.querySelectorAll('.dual-sheet-count-btn');
            for (var i = 0; i < btns.length; i++) {
                btns[i].addEventListener('click', function () {
                    var cnt = parseInt(this.getAttribute('data-sheet-count'), 10) || 1;
                    dualSetSheetCount(cnt);
                });
            }
            dualRenderSheetCountButtons();
        })();
        if (backToScanBtn) backToScanBtn.addEventListener('click', function () {
            // OCR MODE: setelah save sukses tombol ini = Continue ke /check
            try { if (window.__refGoCheck) { window.location.href = window.__refGoCheck; return; } } catch (e) { }
            hideSuccess();
            if (activeOcrAbort) { try { activeOcrAbort.abort(); } catch (e) { } activeOcrAbort = null; }
            activeOcrFilename = null;
            if (ocrPanel) ocrPanel.removeAttribute('data-filename');
            pendingOcrData = null;
            isOcrProcessing = false;
            clearOcrPolling();
            discardLastCapture();
            hideOcrPanel();
            resetSaveButton();
            resetTestButton();
            if (saveCaptureBtn) saveCaptureBtn.disabled = true;
            if (resultCard) resultCard.classList.add('hidden');
            if (scanHeader) scanHeader.classList.remove('hidden');
            try { dualResetAll(); } catch (e) { }
            startCamera();
            try { dualApplyStageToCamera(); } catch (e) { }
        });

        // Test button deprecated — tidak ada lagi di DOM, tapi tetap init untuk backward compat
        testCaptureBtn = document.getElementById('test-capture-btn');
        testBtnIcon = document.getElementById('test-btn-icon');
        testBtnText = document.getElementById('test-btn-text');
        testFeedbackEl = document.getElementById('result-feedback');

        initOcrPanel();

        // Auto OCR AKTIF (2026-09-11 / REVERT OCR MODE): capture Reference
        // otomatis OCR via triggerAutoOcr() → panel + console.
        // if (testCaptureBtn) testCaptureBtn.addEventListener('click', sendToTest);

        showReferenceMenu();
        if (window.App && typeof window.App.onUserLoaded === 'function') {
            window.App.onUserLoaded(function () {
                refCheckSavedDraftBanner();
            });
        }
    });
})();
