/**
 * Медиа-модалка
 */
(function() {
    'use strict';

    /**
     * Экранирует HTML-спецсимволы для безопасной вставки в innerHTML.
     * @param {*} text Значение для экранирования
     * @returns {string}
     */
    function escapeHtml(text) {
        if (text === null || text === undefined) return '';
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    let activeInputTarget = null;
    let urlUploadInProgress = false;
    let deviceUploadInProgress = false;

    function openMediaModal(button, root = false) {
        const group = button.closest('.js-media-input-group');
        if (group) { 
            activeInputTarget = group.querySelector('.js-image-url-input'); 
        }
        const modal = document.getElementById('media-modal');
        if (modal) {
            // data-folder уже задан в media_modal.php, не трогаем
            modal.setAttribute('data-root', root ? '1' : '0');
            modal.classList.add('active');
            const searchInput = document.getElementById('js-media-search');
            if (searchInput && searchInput.value !== '') {
                searchInput.value = '';
            }
            updateMediaGrid();
            refreshGridDims();
        }
    }

    function closeMediaModal() {
        const modal = document.getElementById('media-modal');
        if (modal) { modal.classList.remove('active'); }
        const errorMsg = document.getElementById('upload-error-msg');
        if (errorMsg) { errorMsg.classList.add('hidden'); }
        activeInputTarget = null;
    }

    /**
     * Показывает ошибку загрузки в медиа-модалке.
     * @param {string} message Текст ошибки
     */
    function showUploadError(message) {
        const errorMsg = document.getElementById('upload-error-msg');
        if (errorMsg) {
            errorMsg.textContent = message;
            errorMsg.classList.remove('hidden');
        }
    }

    /**
     * Фильтрует плитки медиа-модалки по имени файла и обновляет счётчик.
     */
    function updateMediaGrid() {
        const grid = document.getElementById('media-grid');
        if (!grid) return;

        const searchInput = document.getElementById('js-media-search');
        const query = searchInput ? searchInput.value.trim().toLowerCase() : '';
        const items = grid.querySelectorAll('.js-media-item');
        let shown = 0;

        for (let i = 0; i < items.length; i++) {
            const url = (items[i].getAttribute('data-url') || '').toLowerCase();
            const matches = query === '' || url.indexOf(query) !== -1;
            items[i].classList.toggle('hidden', !matches);
            if (matches) shown++;
        }

        const total = items.length;
        const countEl = document.getElementById('js-media-count');
        if (countEl) {
            countEl.textContent = query !== '' ? 'Найдено: ' + shown + ' из ' + total : 'Файлов: ' + total;
        }

        const noResults = document.getElementById('js-media-no-results');
        if (noResults) {
            noResults.classList.toggle('hidden', !(total > 0 && shown === 0));
        }
    }

    /**
     * Меняет подпись кнопки «Обзор...» во время загрузки с устройства.
     * @param {string} text Новый текст
     */
    function setDeviceUploadLabel(text) {
        const label = document.getElementById('js-modal-upload-label');
        if (label) label.textContent = text;
    }

    /**
     * Очищает поля загрузки после успешной отправки.
     */
    function clearUploadInputs() {
        const fileInput = document.getElementById('modal-file-input');
        if (fileInput) fileInput.value = '';
        const urlInput = document.getElementById('modal-image-url-input');
        if (urlInput) urlInput.value = '';
    }

    /**
     * Возвращает расширение файла из URL в верхнем регистре.
     * @param {string} url
     * @returns {string}
     */
    function getMediaFileExt(url) {
        const clean = String(url || '').split('?')[0].split('#')[0];
        const dot = clean.lastIndexOf('.');
        if (dot === -1) return '';
        return clean.slice(dot + 1).toUpperCase().slice(0, 5);
    }

    /**
     * Добавляет только что загруженное изображение в сетку модалки.
     * @param {string} url Относительный или абсолютный URL
     */
    function appendUploadedImage(url) {
        const grid = document.getElementById('media-grid');
        const emptyMsg = document.getElementById('empty-grid-msg');
        if (emptyMsg) emptyMsg.remove();
        if (!url) return;

        const newCard = document.createElement('div');
        newCard.className = "media-preview-item group js-media-item";
        newCard.setAttribute('data-url', url);

        // Правильный путь для превью
        const imgSrc = url.startsWith('images/') ? '../' + url : '/' + url;
        const safeImgSrc = escapeHtml(imgSrc);
        const fileName = String(url).split('?')[0].split('#')[0].split('/').pop() || '';
        const ext = getMediaFileExt(url);
        const extBadge = ext
            ? `<div class="absolute bottom-2 right-2 bg-black/70 text-white text-[9px] font-bold px-2 py-0.5 rounded-md backdrop-blur-sm">${escapeHtml(ext)}</div>`
            : '';

        newCard.innerHTML = `
            <img src="${safeImgSrc}" alt="${escapeHtml(fileName)}" loading="lazy" decoding="async" class="w-full h-full object-contain group-hover:scale-105 transition-all duration-300">
            ${extBadge}
            <span class="js-media-dims absolute bottom-2 left-2 hidden bg-black/70 text-white text-[9px] font-bold px-2 py-0.5 rounded-md backdrop-blur-sm"></span>
            <div class="absolute inset-0 bg-slate-900/20 opacity-0 group-hover:opacity-100 transition-all flex items-center justify-center">
                <span class="px-2 py-1 bg-white text-slate-800 text-[10px] font-bold rounded-lg shadow border border-slate-100">Выбрать</span>
            </div>
        `;
        if (grid) { grid.insertBefore(newCard, grid.firstChild); }
        applyImageDims(newCard.querySelector('img'));

        // Новая плитка должна быть видна, даже если был активен поиск.
        const searchInput = document.getElementById('js-media-search');
        if (searchInput && searchInput.value !== '') {
            searchInput.value = '';
        }
        updateMediaGrid();
    }

    /**
     * Общая обработка успешной загрузки по ссылке.
     * @param {{url: string}} data Ответ сервера
     */
    function finishUploadSuccess(data) {
        const url = String(data.url || '');
        appendUploadedImage(url);
        window.selectImageForTarget(url);
        clearUploadInputs();
    }

    /**
     * Заполняет плашку .js-media-dims шириной и высотой после загрузки картинки.
     * @param {HTMLImageElement} img
     */
    function applyImageDims(img) {
        const badge = img.closest('.js-media-item');
        if (!badge) return;
        const dimsEl = badge.querySelector('.js-media-dims');
        if (!dimsEl) return;

        const setDims = function() {
            if (img.naturalWidth > 0 && img.naturalHeight > 0) {
                dimsEl.textContent = img.naturalWidth + '×' + img.naturalHeight;
                dimsEl.classList.remove('hidden');
            }
        };

        if (img.complete) {
            setDims();
        } else {
            img.addEventListener('load', setDims);
        }
    }

    /**
     * Заполняет размеры для всех плиток в сетке медиа-модалки.
     */
    function refreshGridDims() {
        const grid = document.getElementById('media-grid');
        if (!grid) return;
        Array.prototype.forEach.call(grid.querySelectorAll('.js-media-item img'), applyImageDims);
    }

    window.selectImageForTarget = function(url) {
        if (activeInputTarget) {
            activeInputTarget.value = url;
            
            const container = activeInputTarget.closest('.js-media-module-container');
            if (container) {
                const previewImg = container.querySelector('.js-slide-preview-img');
                const placeholder = container.querySelector('.js-slide-preview-placeholder');
                if (previewImg && placeholder) {
                    previewImg.src = '../' + url;
                    previewImg.classList.remove('hidden');
                    placeholder.classList.add('hidden');
                }
            }
            closeMediaModal();
        }
    };

    window.updatePreviewOnManualInput = function(input) {
        const container = input.closest('.js-media-module-container');
        if (!container) return;
        
        const previewImg = container.querySelector('.js-slide-preview-img');
        const placeholder = container.querySelector('.js-slide-preview-placeholder');
        if (!previewImg || !placeholder) return;

        const val = input.value.trim();
        if (val === '') {
            previewImg.classList.add('hidden');
            placeholder.classList.remove('hidden');
            previewImg.src = '';
        } else {
            previewImg.src = (val.startsWith('http://') || val.startsWith('https://')) ? val : '../' + val;
            previewImg.classList.remove('hidden');
            placeholder.classList.add('hidden');
        }
    };

    window.zoomCarouselImage = function(previewElement) {
        const img = previewElement.querySelector('.js-slide-preview-img');
        const zoomModal = document.getElementById('carousel-zoom-modal');
        const zoomTargetImg = document.getElementById('zoom-modal-target-img');
        if (img && !img.classList.contains('hidden') && img.src) {
            zoomTargetImg.src = img.src;
            if (zoomModal) { zoomModal.classList.add('active'); }
        }
    };

    window.closeZoomModal = function() {
        const zoomModal = document.getElementById('carousel-zoom-modal');
        if (zoomModal) { zoomModal.classList.remove('active'); }
    };

    /**
     * Загружает одно или несколько изображений с устройства (выбор или drag & drop).
     * @param {FileList|File[]|null} droppedFiles Файлы из drag & drop
     */
    function uploadImageFromDevice(droppedFiles = null) {
        if (deviceUploadInProgress || urlUploadInProgress) return;

        const fileInput = document.getElementById('modal-file-input');
        const errorMsg = document.getElementById('upload-error-msg');
        const modalContainer = document.getElementById('media-modal');

        const filesSource = droppedFiles || (fileInput ? fileInput.files : null);
        if (!filesSource || filesSource.length === 0) return;
        const files = Array.prototype.slice.call(filesSource);
        if (errorMsg) { errorMsg.classList.add('hidden'); }

        const targetFolder = modalContainer ? modalContainer.getAttribute('data-folder') : '';
        const uploadToRoot = modalContainer ? modalContainer.getAttribute('data-root') === '1' : false;
        const csrfInput = document.querySelector('form input[name="csrf_token"]');
        const secureToken = csrfInput ? csrfInput.value : '';

        deviceUploadInProgress = true;
        let uploadedCount = 0;
        let lastUploadedUrl = '';
        let firstError = '';

        function finishDeviceUpload() {
            deviceUploadInProgress = false;
            setDeviceUploadLabel('Обзор...');
            if (fileInput) fileInput.value = '';

            if (uploadedCount > 0 && firstError === '') {
                clearUploadInputs();
                window.selectImageForTarget(lastUploadedUrl);
            } else if (uploadedCount > 0) {
                showUploadError(firstError + ' Загружено: ' + uploadedCount + ' из ' + files.length + '.');
            } else {
                showUploadError(firstError || 'Не удалось загрузить изображение.');
            }
        }

        function uploadAt(index) {
            if (index >= files.length) {
                finishDeviceUpload();
                return;
            }

            setDeviceUploadLabel('Загружаем ' + (index + 1) + ' из ' + files.length + '...');

            const formData = new FormData();
            formData.append('carousel_file', files[index]);
            formData.append('ajax_upload_carousel_img', '1');
            formData.append('target_folder', targetFolder);
            formData.append('upload_to_root', uploadToRoot ? '1' : '0');
            formData.append('csrf_token', secureToken);

            fetch(window.location.href, { method: 'POST', body: formData })
            .then(response => response.json())
            .then(data => {
                if (data && data.success && data.url) {
                    const url = String(data.url);
                    uploadedCount++;
                    lastUploadedUrl = url;
                    appendUploadedImage(url);
                } else if (!firstError) {
                    firstError = (data && data.error) ? String(data.error) : 'Не удалось загрузить изображение.';
                }
            })
            .catch(() => {
                if (!firstError) firstError = 'Системная ошибка соединения.';
            })
            .then(() => {
                uploadAt(index + 1);
            });
        }

        uploadAt(0);
    }

    function uploadImageFromUrl() {
        if (urlUploadInProgress || deviceUploadInProgress) return;

        const urlInput = document.getElementById('modal-image-url-input');
        const urlBtn = document.getElementById('modal-image-url-btn');
        const modalContainer = document.getElementById('media-modal');
        const errorMsg = document.getElementById('upload-error-msg');

        const rawUrl = urlInput ? urlInput.value.trim() : '';
        let normalizedUrl = '';
        try {
            const parsed = new URL(rawUrl);
            if (parsed.protocol === 'http:' || parsed.protocol === 'https:') {
                normalizedUrl = parsed.href;
            }
        } catch (e) {
            normalizedUrl = '';
        }

        if (!normalizedUrl) {
            showUploadError('Укажите корректную ссылку http:// или https://.');
            if (urlInput) urlInput.focus();
            return;
        }

        if (errorMsg) { errorMsg.classList.add('hidden'); }

        const targetFolder = modalContainer ? modalContainer.getAttribute('data-folder') : '';
        const uploadToRoot = modalContainer ? modalContainer.getAttribute('data-root') === '1' : false;
        const csrfInput = document.querySelector('form input[name="csrf_token"]');
        const secureToken = csrfInput ? csrfInput.value : '';

        const formData = new FormData();
        formData.append('image_url', normalizedUrl);
        formData.append('ajax_upload_carousel_img', '1');
        formData.append('target_folder', targetFolder);
        formData.append('upload_to_root', uploadToRoot ? '1' : '0');
        formData.append('csrf_token', secureToken);

        urlUploadInProgress = true;
        if (urlBtn) {
            urlBtn.disabled = true;
            const label = urlBtn.querySelector('.js-url-btn-label');
            if (label) label.textContent = 'Загружаем...';
        }
        if (urlInput) urlInput.disabled = true;

        fetch(window.location.href, { method: 'POST', body: formData })
        .then(response => response.json())
        .then(data => {
            if (data.success) {
                finishUploadSuccess(data);
            } else {
                showUploadError(data.error || 'Не удалось загрузить изображение по ссылке.');
            }
        })
        .catch(() => {
            showUploadError('Системная ошибка соединения.');
        })
        .then(() => {
            urlUploadInProgress = false;
            if (urlBtn) {
                urlBtn.disabled = false;
                const label = urlBtn.querySelector('.js-url-btn-label');
                if (label) label.textContent = 'Загрузить по ссылке';
            }
            if (urlInput) urlInput.disabled = false;
        });
    }

    // Делегирование кликов по плиткам медиа-модалки и закрытие по клику на фон.
    // Без DOMContentLoaded — модалка может подключаться после его срабатывания.
    document.addEventListener('click', function(e) {
        const modal = document.getElementById('media-modal');
        if (modal && modal.classList.contains('active') && e.target === modal) {
            closeMediaModal();
            return;
        }

        const item = e.target.closest('.js-media-item');
        if (!item) return;
        const url = item.getAttribute('data-url');
        if (url) {
            window.selectImageForTarget(url);
        }
    });

    // Поиск по имени файла в медиа-модалке.
    document.addEventListener('input', function(e) {
        if (e.target && e.target.id === 'js-media-search') {
            updateMediaGrid();
        }
    });

    // Enter в поле ссылки запускает загрузку, Escape закрывает модалку.
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') {
            const zoomModal = document.getElementById('carousel-zoom-modal');
            if (zoomModal && zoomModal.classList.contains('active')) {
                e.preventDefault();
                window.closeZoomModal();
                return;
            }

            const modal = document.getElementById('media-modal');
            if (modal && modal.classList.contains('active')) {
                const active = document.activeElement;
                if (active && active.id === 'js-media-search' && active.value !== '') {
                    active.value = '';
                    updateMediaGrid();
                    e.preventDefault();
                    return;
                }
                e.preventDefault();
                closeMediaModal();
            }
            return;
        }

        if (e.key !== 'Enter') return;
        const target = e.target;
        if (target && target.id === 'modal-image-url-input') {
            e.preventDefault();
            uploadImageFromUrl();
        }
    });

    // Drag & Drop — делегирование на document (модалка может подключаться после DOMContentLoaded).
    (function initDragAndDrop() {
        var dragEvents = ['dragenter', 'dragover', 'dragleave', 'drop'];

        // Глобальный preventDefault, чтобы браузер не открывал файл при промахе мимо dropZone
        document.addEventListener('dragover', function(e) { e.preventDefault(); }, false);
        document.addEventListener('drop', function(e) { e.preventDefault(); }, false);

        // Обработка наведения/ухода/бросания — только когда цель внутри .modal-upload-inline-bar
        dragEvents.forEach(function(eventName) {
            document.addEventListener(eventName, function(e) {
                var dropZone = e.target.closest ? e.target.closest('.modal-upload-inline-bar') : null;
                if (!dropZone) return;

                e.preventDefault();

                if (eventName === 'dragenter' || eventName === 'dragover') {
                    dropZone.classList.add('drag-over');
                } else {
                    dropZone.classList.remove('drag-over');
                }

                if (eventName === 'drop') {
                    var dt = e.dataTransfer;
                    if (dt && dt.files && dt.files.length > 0) {
                        uploadImageFromDevice(dt.files);
                    }
                }
            }, false);
        });
    })();

    // Выносим функции в глобальную область
    window.openMediaModal = openMediaModal;
    window.closeMediaModal = closeMediaModal;
    window.uploadImageFromDevice = uploadImageFromDevice;
    window.uploadImageFromUrl = uploadImageFromUrl;
})();