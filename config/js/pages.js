/**
 * pages.js — Управление страницами (админка)
 * Генерация slug, валидация формы, переключение полей статуса.
 */
(function() {
    'use strict';

    // ===== ХЕЛПЕР ЭКРАНИРОВАНИЯ =====
    function escapeHtml(text) {
        if (text === null || text === undefined) return '';
        return String(text)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    // ===== ВНУТРЕННИЕ ПЕРЕМЕННЫЕ (приватные для IIFE) =====

    // ===== ВНУТРЕННИЕ ПЕРЕМЕННЫЕ (приватные для IIFE) =====
    var titleInput = null;
    var slugInput = null;
    var slugPreview = null;
    var pageForm = null;
    var slugManuallyEdited = false;
    var slugGenerated = false;
    var slugStatusTimer = null;
    var slugCheckRequest = 0;

    // ===== ЛОКАЛЬНАЯ ТРАНСЛИТЕРАЦИЯ (fallback без filemanager) =====
    // Серверный translit живёт в плагине filemanager, а на чистой установке
    // его нет. Без карты кириллица вырезалась и slug оставался пустым.
    var translitMap = {
        'а': 'a', 'б': 'b', 'в': 'v', 'г': 'g', 'д': 'd', 'е': 'e', 'ё': 'e',
        'ж': 'zh', 'з': 'z', 'и': 'i', 'й': 'y', 'к': 'k', 'л': 'l', 'м': 'm',
        'н': 'n', 'о': 'o', 'п': 'p', 'р': 'r', 'с': 's', 'т': 't', 'у': 'u',
        'ф': 'f', 'х': 'h', 'ц': 'c', 'ч': 'ch', 'ш': 'sh', 'щ': 'sch',
        'ъ': '', 'ы': 'y', 'ь': '', 'э': 'e', 'ю': 'yu', 'я': 'ya',
        'і': 'i', 'ї': 'yi', 'є': 'ye', 'ґ': 'g', 'ў': 'u'
    };

    function localSlug(text) {
        var lower = String(text).toLowerCase();
        var out = '';
        for (var i = 0; i < lower.length; i++) {
            var ch = lower.charAt(i);
            out += Object.prototype.hasOwnProperty.call(translitMap, ch) ? translitMap[ch] : ch;
        }
        return out;
    }

    function applySlug(raw) {
        var slug = String(raw || '')
            .toLowerCase()
            .replace(/[^\w\s-]/g, '')
            .replace(/[\s_-]+/g, '-')
            .replace(/^-+|-+$/g, '');

        if (slugInput) {
            slugInput.value = slug;
            slugInput.dispatchEvent(new Event('input', { bubbles: true }));
        }
        if (slugPreview) slugPreview.textContent = '/' + slug;
        slugGenerated = true;
        return slug;
    }

    // ===== ГЕНЕРАЦИЯ SLUG ЧЕРЕЗ AJAX-ТРАНСЛИТЕРАЦИЮ =====
    function generateSlug(title, callback) {
        if (!title.trim() || slugGenerated) {
            if (callback) callback(slugInput ? slugInput.value : '');
            return;
        }

        var csrfInput = document.querySelector('input[name="csrf_token"]');
        var csrfToken = csrfInput ? csrfInput.value : '';

        var formData = new FormData();
        formData.append('text', title);
        formData.append('csrf_token', csrfToken);

        fetch('index.php?ajax=translit', {
            method: 'POST',
            body: formData
        })
        .then(function(response) { return response.json(); })
        .then(function(data) {
            var serverSlug = data && typeof data.transliterated === 'string' ? data.transliterated : '';
            var slug = applySlug(serverSlug !== '' ? serverSlug : localSlug(title));
            if (callback) callback(slug);
        })
        .catch(function() {
            // Fallback: локальная транслитерация без сервера
            var slug = applySlug(localSlug(title));
            if (callback) callback(slug);
        });
    }

    // ===== ИНИЦИАЛИЗАЦИЯ ПОЛЕЙ SLUG =====
    function initSlugFields() {
        titleInput = document.querySelector('input[name="title"]');
        slugInput = document.getElementById('slug-input');
        slugPreview = document.getElementById('slug-preview');
        pageForm = document.querySelector('form[action*="action=create"], form[action*="action=edit"]');

        if (!titleInput || !slugInput) {
            return;
        }

        // Потеря фокуса с заголовка — генерируем slug, если он пуст
        titleInput.addEventListener('blur', function() {
            var title = this.value.trim();
            var slug = slugInput.value.trim();
            if (!slug && !slugGenerated && title) {
                generateSlug(title);
            }
        });

        if (slugPreview) {
            slugInput.addEventListener('focus', function() {
                slugManuallyEdited = true;
            });

            slugInput.addEventListener('input', function() {
                slugPreview.textContent = '/' + (this.value.trim() || '');
            });

            slugInput.addEventListener('blur', function() {
                if (!this.value.trim()) {
                    slugManuallyEdited = false;
                    slugGenerated = false;
                }
            });
        }

        initSlugAvailability();
    }

    // ===== ПРОВЕРКА ЗАНЯТОСТИ SLUG =====
    // AJAX-запрос к ядру при вводе ЧПУ: показывает, что адрес занят.
    // Своя страница (page_id) занятой не считается.
    function initSlugAvailability() {
        if (!slugInput) {
            return;
        }

        var statusEl = document.querySelector('.js-slug-status');
        var pageIdInput = document.querySelector('input[name="page_id"]');
        var pageId = pageIdInput ? pageIdInput.value : '';

        function setStatus(text, modifier) {
            if (!statusEl) {
                return;
            }
            statusEl.textContent = text || '';
            statusEl.classList.remove('text-rose-500', 'text-amber-600', 'font-semibold');
            if (modifier) {
                statusEl.classList.add(modifier, 'font-semibold');
            }
        }

        function checkSlug() {
            var slug = slugInput.value.trim();
            if (!slug) {
                slugCheckRequest++;
                setStatus('');
                return;
            }

            var csrfInput = document.querySelector('input[name="csrf_token"]');
            var csrfToken = csrfInput ? csrfInput.value : '';
            var requestId = ++slugCheckRequest;

            var formData = new FormData();
            formData.append('slug', slug);
            formData.append('page_id', pageId);
            formData.append('csrf_token', csrfToken);

            fetch('index.php?ajax=check_slug', {
                method: 'POST',
                body: formData
            })
            .then(function(response) { return response.json(); })
            .then(function(data) {
                if (requestId !== slugCheckRequest) {
                    return;
                }
                if (data && data.available) {
                    setStatus('');
                } else if (data && data.reason === 'busy') {
                    setStatus(data.message || 'Адрес уже занят другой страницей.', 'text-rose-500');
                } else if (data && data.reason === 'invalid') {
                    setStatus(data.message || 'Недопустимые символы.', 'text-amber-600');
                } else {
                    setStatus('');
                }
            })
            .catch(function() {
                if (requestId === slugCheckRequest) {
                    setStatus('');
                }
            });
        }

        slugInput.addEventListener('input', function() {
            if (slugStatusTimer) {
                window.clearTimeout(slugStatusTimer);
                slugStatusTimer = null;
            }
            slugCheckRequest++;
            setStatus('');
            if (!this.value.trim()) {
                return;
            }
            slugStatusTimer = window.setTimeout(checkSlug, 300);
        });

        slugInput.addEventListener('blur', function() {
            if (slugStatusTimer) {
                window.clearTimeout(slugStatusTimer);
                slugStatusTimer = null;
            }
            checkSlug();
        });

        if (slugInput.value.trim()) {
            checkSlug();
        }
    }

    // ===== ВАЛИДАЦИЯ ФОРМЫ ПРИ ОТПРАВКЕ =====
    function initFormValidation() {
        if (!pageForm) {
            return;
        }

        pageForm.addEventListener('submit', function(e) {
            var title = titleInput ? titleInput.value.trim() : '';

            // 1. Заголовок обязателен
            if (!title) {
                e.preventDefault();

                var sectionsContainer = document.getElementById('page-sections');
                if (sectionsContainer) {
                    var firstSection = sectionsContainer.firstElementChild;
                    if (firstSection) {
                        var content = firstSection.querySelector('.section-content');
                        var arrow = firstSection.querySelector('.section-arrow');
                        if (content) content.classList.remove('hidden');
                        if (arrow) arrow.classList.replace('icon-chevron-right', 'icon-chevron-down');
                    }
                }

                titleInput.focus();
                alert('Пожалуйста, заполните заголовок страницы.');
                return;
            }

            // 2. Если slug пуст — генерируем перед сабмитом
            var slug = slugInput ? slugInput.value.trim() : '';
            if (!slug) {
                e.preventDefault();
                generateSlug(title, function(generated) {
                    if (!generated) {
                        alert('Не удалось сгенерировать ЧПУ. Введите slug вручную: латиница, цифры, дефис или подчёркивание.');
                        if (slugInput) {
                            slugInput.focus();
                            slugInput.scrollIntoView({ block: 'center' });
                        }
                        return;
                    }
                    if (getDraftKey() === DRAFT_PREFIX + 'new') {
                        removeDraft();
                    }
                    pageForm.submit();
                });
            }
        });
    }
    
    // ===== ПЕРЕКЛЮЧЕНИЕ ПОЛЕЙ СТАТУСА ПУБЛИКАЦИИ =====
    window.toggleStatusFields = function() {
        var radios = document.querySelectorAll('input[name="status"]');
        var activeStatus = null;
        radios.forEach(function(r) { if (r.checked) activeStatus = r.value; });

        var datesRow = document.getElementById('js-dates-row');
        var publishField = document.getElementById('js-publish-at-field');
        var unpublishField = document.getElementById('js-unpublish-at-field');
        var publishInput = document.getElementById('publish-at-input');
        var unpublishInput = document.getElementById('unpublish-at-input');
        var requiredStar = document.querySelector('.js-required-star');

        // Подсветка активной radio-карточки
        document.querySelectorAll('.js-status-radio').forEach(function(label) {
            var input = label.querySelector('input[type="radio"]');
            if (input && input.checked) {
                label.classList.add('border-[var(--primary-color)]', 'bg-emerald-50/30');
            } else {
                label.classList.remove('border-[var(--primary-color)]', 'bg-emerald-50/30');
            }
        });

        // Полей дат может не быть: планирование доступно только при активном
        // плагине автопубликации. Подсветку выше это не отменяет.
        if (!datesRow || !publishField || !unpublishField || !publishInput || !unpublishInput) return;

        // Хелперы для управления состоянием
        function setDisabled(input, disabled) {
            input.disabled = disabled;
            if (disabled) {
                input.classList.add('bg-slate-100', 'text-slate-400', 'cursor-not-allowed');
                input.classList.remove('bg-white');
            } else {
                input.classList.remove('bg-slate-100', 'text-slate-400', 'cursor-not-allowed');
                input.classList.add('bg-white');
            }
        }

        function clearInput(input) {
            input.value = '';
        }

        // Логика по статусу
        if (activeStatus === 'draft' || activeStatus === 'archived') {
            // Скрываем всю строку с датами
            datesRow.style.display = 'none';
            publishInput.required = false;
            unpublishInput.required = false;
            clearInput(publishInput);
            clearInput(unpublishInput);
            setDisabled(publishInput, false);
            setDisabled(unpublishInput, false);
        }
        else if (activeStatus === 'scheduled') {
            // Обе даты активны, publish_at обязателен
            datesRow.style.display = '';
            publishField.style.display = '';
            unpublishField.style.display = '';
            publishInput.required = true;
            unpublishInput.required = false;
            setDisabled(publishInput, false);
            setDisabled(unpublishInput, false);
            if (requiredStar) requiredStar.style.display = '';
        }
        else if (activeStatus === 'published') {
            // publish_at выключен, unpublish_at опционален
            datesRow.style.display = '';
            publishField.style.display = '';
            unpublishField.style.display = '';
            publishInput.required = false;
            unpublishInput.required = false;
            clearInput(publishInput);
            setDisabled(publishInput, true);
            setDisabled(unpublishInput, false);
            if (requiredStar) requiredStar.style.display = 'none';
        }
    };

    // ===== АВТОСОХРАНЕНИЕ ЧЕРНОВИКА =====
    var DRAFT_PREFIX = 'alpinPageDraft:';
    var draftBaseline = '';
    var draftLastSaved = '';
    var draftTimer = null;
    var draftSuppressed = false;

    /**
     * Ключ черновика: ID страницы или `new` для создания.
     * @returns {string}
     */
    function getDraftKey() {
        var idInput = pageForm ? pageForm.querySelector('input[name="page_id"]') : null;
        var id = idInput ? idInput.value : '';
        return DRAFT_PREFIX + (id || 'new');
    }

    /**
     * Возвращает ряды конструктора из памяти или скрытого поля.
     * @returns {Array}
     */
    function getConstructorRows() {
        if (window.constructor && Array.isArray(window.constructor.data)) {
            return window.constructor.data;
        }
        var rowsInput = document.getElementById('rows-json-input');
        if (!rowsInput) {
            return [];
        }
        try {
            return JSON.parse(rowsInput.value || '[]');
        } catch (e) {
            return [];
        }
    }

    /**
     * Собирает состояние формы для черновика.
     * @returns {{fields: Object, rows: Array}}
     */
    function collectDraftState() {
        var state = { fields: {}, rows: getConstructorRows() };
        if (!pageForm) {
            return state;
        }

        var elements = pageForm.elements;
        for (var i = 0; i < elements.length; i++) {
            var el = elements[i];
            var name = el.name;
            if (!name || el.disabled) {
                continue;
            }
            if (name === 'csrf_token' || name === 'save_page' || name === 'page_action' || name === 'rows_json') {
                continue;
            }
            if (el.type === 'file' || el.type === 'submit' || el.type === 'button') {
                continue;
            }

            if (el.type === 'checkbox') {
                if (!state.fields[name]) {
                    state.fields[name] = [];
                }
                if (el.checked) {
                    state.fields[name].push(el.value || '1');
                }
            } else if (el.type === 'radio') {
                if (el.checked) {
                    state.fields[name] = el.value;
                }
            } else if (el.tagName === 'SELECT' && el.multiple) {
                var values = [];
                for (var j = 0; j < el.options.length; j++) {
                    if (el.options[j].selected) {
                        values.push(el.options[j].value);
                    }
                }
                state.fields[name] = values;
            } else {
                state.fields[name] = el.value;
            }
        }

        return state;
    }

    /**
     * Удаляет черновик текущей страницы.
     */
    function removeDraft() {
        try {
            window.localStorage.removeItem(getDraftKey());
        } catch (e) {
            // localStorage может быть недоступен — молча пропускаем
        }
    }

    /**
     * Сохраняет черновик в localStorage.
     */
    function saveDraft() {
        if (draftTimer) {
            window.clearTimeout(draftTimer);
            draftTimer = null;
        }
        if (!pageForm || draftSuppressed) {
            return;
        }

        var state = collectDraftState();
        var json = JSON.stringify(state);

        if (json === draftBaseline) {
            // Все правки отменены — черновик больше не нужен
            if (draftLastSaved !== draftBaseline) {
                removeDraft();
            }
            draftLastSaved = json;
            return;
        }
        if (json === draftLastSaved) {
            return;
        }

        draftLastSaved = json;
        try {
            window.localStorage.setItem(getDraftKey(), JSON.stringify({
                savedAt: Date.now(),
                state: state
            }));
        } catch (e) {
            // Переполнение или запрет localStorage — не мешаем работе формы
        }
    }

    /**
     * Планирует сохранение черновика с задержкой.
     */
    function scheduleDraftSave() {
        if (draftTimer) {
            window.clearTimeout(draftTimer);
        }
        draftTimer = window.setTimeout(saveDraft, 1500);
    }

    /**
     * Применяет ряды конструктора из черновика.
     * @param {Array} rows
     */
    function applyDraftRows(rows) {
        var json = JSON.stringify(rows || []);
        var dataEl = document.getElementById('constructor-data');
        var rowsInput = document.getElementById('rows-json-input');
        if (dataEl) {
            dataEl.value = json;
        }
        if (rowsInput) {
            rowsInput.value = json;
        }
        if (window.constructor) {
            window.constructor.data = rows || [];
            window.constructor.render();
            window.constructor.applyUserClasses();
            window.constructor.setupEventHandlers();
            if (typeof window.initAccordion === 'function') {
                window.initAccordion(true);
            }
        }
    }

    /**
     * Переносит поля из черновика в форму.
     * @param {Object} fields
     */
    function applyDraftFields(fields) {
        if (!pageForm || !fields) {
            return;
        }

        var elements = pageForm.elements;
        for (var i = 0; i < elements.length; i++) {
            var el = elements[i];
            var name = el.name;
            if (!name || !Object.prototype.hasOwnProperty.call(fields, name)) {
                continue;
            }

            var value = fields[name];
            if (el.type === 'checkbox') {
                el.checked = Array.isArray(value) && value.indexOf(el.value || '1') !== -1;
            } else if (el.type === 'radio') {
                el.checked = (String(value) === el.value);
            } else if (el.tagName === 'SELECT' && el.multiple) {
                var values = Array.isArray(value) ? value : [];
                for (var j = 0; j < el.options.length; j++) {
                    el.options[j].selected = values.indexOf(el.options[j].value) !== -1;
                }
            } else {
                el.value = value === null || value === undefined ? '' : String(value);
            }

            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.dispatchEvent(new Event('change', { bubbles: true }));
        }

        if (typeof window.toggleStatusFields === 'function') {
            window.toggleStatusFields();
        }
    }

    /**
     * Показывает баннер с предложением восстановить черновик.
     * @param {Object} draft
     */
    function showDraftBanner(draft) {
        var banner = document.getElementById('page-draft-banner');
        if (!banner) {
            return;
        }

        var timeEl = document.getElementById('page-draft-time');
        if (timeEl) {
            var when = '';
            if (draft.savedAt) {
                when = new Date(draft.savedAt).toLocaleString('ru-RU', {
                    day: '2-digit',
                    month: '2-digit',
                    year: 'numeric',
                    hour: '2-digit',
                    minute: '2-digit'
                });
            }
            timeEl.textContent = when
                ? 'Сохранён ' + when + '. Восстановить правки?'
                : 'Есть несохранённые правки. Восстановить их?';
        }

        var restoreBtn = document.getElementById('page-draft-restore');
        var discardBtn = document.getElementById('page-draft-discard');

        if (restoreBtn) {
            restoreBtn.onclick = function () {
                applyDraftFields(draft.state.fields || {});
                applyDraftRows(draft.state.rows || []);
                banner.classList.add('hidden');
                scheduleDraftSave();
            };
        }
        if (discardBtn) {
            discardBtn.onclick = function () {
                removeDraft();
                draftLastSaved = draftBaseline;
                draftSuppressed = true;
                banner.classList.add('hidden');
            };
        }

        banner.classList.remove('hidden');
    }

    /**
     * Инициализирует автосохранение и восстановление черновика.
     */
    function initDraftAutosave() {
        if (!pageForm) {
            return;
        }

        draftBaseline = JSON.stringify(collectDraftState());
        draftLastSaved = draftBaseline;

        var stored = null;
        try {
            stored = window.localStorage.getItem(getDraftKey());
        } catch (e) {
            stored = null;
        }

        if (stored) {
            var draft = null;
            try {
                draft = JSON.parse(stored);
            } catch (e) {
                draft = null;
            }

            if (draft && draft.state) {
                // Черновик совпал с сохранённой страницей — просто удаляем
                if (JSON.stringify(draft.state) === draftBaseline) {
                    removeDraft();
                } else {
                    showDraftBanner(draft);
                }
            } else {
                removeDraft();
            }
        }

        pageForm.addEventListener('input', function () {
            draftSuppressed = false;
            scheduleDraftSave();
        });
        pageForm.addEventListener('change', function () {
            draftSuppressed = false;
            scheduleDraftSave();
        });

        // Создание страницы: после успешной отправки черновик больше не нужен.
        if (getDraftKey() === DRAFT_PREFIX + 'new') {
            pageForm.addEventListener('submit', function (event) {
                window.setTimeout(function () {
                    if (!event.defaultPrevented) {
                        removeDraft();
                    }
                }, 0);
            });
        }

        window.addEventListener('pagehide', saveDraft);
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'hidden') {
                saveDraft();
            }
        });

        // Конструктор меняет данные без событий input/change — подстраховка
        window.setInterval(function () {
            if (JSON.stringify(collectDraftState()) !== draftLastSaved) {
                saveDraft();
            }
        }, 5000);

        // Осознанная отмена: локальная копия больше не нужна.
        var cancelLink = document.getElementById('page-cancel-link');
        if (cancelLink) {
            cancelLink.addEventListener('click', function () {
                removeDraft();
                draftSuppressed = true;
                draftLastSaved = draftBaseline;
                if (pageForm) {
                    pageForm.dispatchEvent(new Event('alpin:form-clean'));
                }
            });
        }
    }

    // ===== ТОЧКА ВХОДА =====
    function init() {
        initSlugFields();
        initFormValidation();
        window.toggleStatusFields();
        initDraftAutosave();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

})();