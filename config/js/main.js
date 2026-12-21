/**
 * main.js — Админка
 * Аккордеон, бургер-меню, безопасность, тёмная тема
 */
(function() {
    'use strict';

    // ===== 1. ЛОГИКА ЭКРАНА ВХОДА =====
    function initLoginToggle() {
        var loginBox = document.getElementById('login-box');
        var generatorBox = document.getElementById('generator-box');
        var showGenBtn = document.getElementById('show-gen-btn');
        var showLoginBtn = document.getElementById('show-login-btn');

        if (!loginBox || !generatorBox || !showGenBtn || !showLoginBtn) {
            return;
        }

        showGenBtn.addEventListener('click', function() {
            loginBox.classList.add('hidden');
            generatorBox.classList.remove('hidden');
        });

        showLoginBtn.addEventListener('click', function() {
            generatorBox.classList.add('hidden');
            loginBox.classList.remove('hidden');
        });
    }

    // ===== 2. БЕЗОПАСНОСТЬ: КОНТРОЛЬ ПОЛЕЙ =====
    function initSecurityCheck() {
        var secLoginInput = document.querySelector('input[name="sec_login"]');
        var secPasswordInput = document.getElementById('sec-password');

        if (!secLoginInput || !secPasswordInput) {
            return;
        }

        var originalLogin = secLoginInput.value.trim();

        function checkSecurityChanges() {
            var currentLogin = secLoginInput.value.trim();

            if (currentLogin !== originalLogin) {
                secPasswordInput.setAttribute('required', 'required');
                secPasswordInput.classList.add('border-rose-300');
            } else {
                secPasswordInput.removeAttribute('required');
                secPasswordInput.classList.remove('border-rose-300');
            }
        }

        secLoginInput.addEventListener('input', checkSecurityChanges);
        secPasswordInput.addEventListener('input', checkSecurityChanges);
    }

    // ===== 2.1 ПОДТВЕРЖДЕНИЕ ОПАСНЫХ ДЕЙСТВИЙ ПАРОЛЕМ =====
    function initSecurityConfirm() {
        var forms = document.querySelectorAll('form[data-sec-confirm]');
        var modal = document.querySelector('.js-security-confirm');

        if (!forms.length || !modal) {
            return;
        }

        // Без JavaScript аварийное поле пароля остаётся видимым.
        var fallbacks = document.querySelectorAll('[data-sec-password-fallback]');
        for (var i = 0; i < fallbacks.length; i++) {
            fallbacks[i].classList.add('hidden');
        }

        var textBox = modal.querySelector('.js-security-confirm-text');
        var modalForm = modal.querySelector('.js-security-confirm-form');
        var passwordInput = modalForm ? modalForm.querySelector('input[name="sec_current_password"]') : null;
        var errorBox = modal.querySelector('.js-security-confirm-error');
        var submitBtn = modal.querySelector('.js-security-confirm-submit');
        var cancelBtn = modal.querySelector('.js-security-confirm-cancel');

        if (!modalForm || !passwordInput || !errorBox || !submitBtn || !cancelBtn) {
            return;
        }

        var messages = {
            save: 'Сохранить настройки безопасности?',
            unban: 'Разблокировать IP-адрес?',
            ban: 'Занести IP-адрес в постоянный чёрный список?'
        };
        // form.submit() не передаёт имя нажатой кнопки, поэтому флаг действия
        // добавляем скрытым полем — на нём держится POST-роутинг админки.
        var actionFlags = {
            save: 'save_security',
            unban: 'action_unban',
            ban: 'action_manual_ban'
        };
        var pendingForm = null;
        var pendingAction = '';
        var isChecking = false;
        // Номер поколения модалки. Растёт при каждом открытии/закрытии и при
        // отправке: ответ, пришедший после смены поколения, игнорируется.
        var confirmSeq = 0;

        function showError(message) {
            errorBox.textContent = message;
            errorBox.classList.remove('hidden');
        }

        function openModal(form, action) {
            confirmSeq++;
            // Прошлый запрос мог остаться «в полёте», а его ответ — проигнорирован
            // (модалку закрыли). Сбрасываем состояние, иначе форма не отправится.
            isChecking = false;
            submitBtn.disabled = false;
            submitBtn.classList.remove('opacity-60');
            pendingForm = form;
            pendingAction = action;

            var text = messages[action] || 'Подтвердите действие текущим паролем.';
            var ipInput = form.querySelector('input[name="unban_ip"], input[name="manual_ban_ip"]');
            if (ipInput && ipInput.value.trim() !== '') {
                text = text.replace('IP-адрес', 'IP-адрес ' + ipInput.value.trim());
            }
            if (textBox) {
                textBox.textContent = text;
            }

            errorBox.textContent = '';
            errorBox.classList.add('hidden');
            passwordInput.value = '';
            modal.classList.remove('hidden');
            modal.classList.add('flex');

            window.setTimeout(function() {
                passwordInput.focus();
            }, 30);
        }

        function closeModal() {
            confirmSeq++;
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            passwordInput.value = '';
            pendingForm = null;
            pendingAction = '';
        }

        for (var j = 0; j < forms.length; j++) {
            forms[j].addEventListener('submit', function(event) {
                var action = this.getAttribute('data-sec-confirm') || '';
                if (!messages[action]) {
                    return;
                }
                event.preventDefault();
                openModal(this, action);
            });
        }

        cancelBtn.addEventListener('click', closeModal);

        modal.addEventListener('click', function(event) {
            if (event.target === modal) {
                closeModal();
            }
        });

        document.addEventListener('keydown', function(event) {
            if (event.key === 'Escape' && !modal.classList.contains('hidden')) {
                closeModal();
            }
        });

        modalForm.addEventListener('submit', function(event) {
            event.preventDefault();

            if (isChecking || !pendingForm) {
                return;
            }

            var password = passwordInput.value;
            if (password === '') {
                showError('Введите текущий пароль.');
                passwordInput.focus();
                return;
            }

            // Фиксируем цель до запроса: пока он идёт, модалку могут закрыть
            // или переоткрыть для другой формы — тогда ответ уже не нужен.
            var form = pendingForm;
            var action = pendingAction;
            var seq = ++confirmSeq;

            var csrfInput = form.querySelector('input[name="csrf_token"]');
            var data = new FormData();
            data.append('csrf_token', csrfInput ? csrfInput.value : '');
            data.append('security_confirm', '1');
            data.append('confirm_action', action);
            data.append('sec_current_password', password);

            isChecking = true;
            errorBox.classList.add('hidden');
            submitBtn.disabled = true;
            submitBtn.classList.add('opacity-60');

            fetch('index.php', {
                method: 'POST',
                body: data,
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(function(response) {
                    if (!response.ok) {
                        throw new Error('http');
                    }
                    return response.json();
                })
                .then(function(json) {
                    if (seq !== confirmSeq) {
                        return;
                    }
                    if (json && json.logout) {
                        window.location.href = 'index.php?msg=security_failed';
                        return;
                    }
                    if (!json || !json.ok) {
                        showError((json && json.error) ? json.error : 'Не удалось проверить пароль.');
                        return;
                    }

                    var flag = actionFlags[action] || '';
                    closeModal();

                    if (flag) {
                        var hidden = document.createElement('input');
                        hidden.type = 'hidden';
                        hidden.name = flag;
                        hidden.value = '1';
                        form.appendChild(hidden);
                    }

                    // form.submit() не вызывает событие submit — повторного
                    // перехвата модалкой не будет.
                    form.submit();
                })
                .catch(function(err) {
                    if (seq !== confirmSeq) {
                        return;
                    }
                    // 403 — истёк CSRF-токен или сессия; 5xx — сбой сервера.
                    // Ответ в этом случае не JSON, поэтому разбираем по статусу.
                    if (err && err.message === 'http') {
                        showError('Сессия истекла или сервер отклонил запрос. Обновите страницу.');
                        return;
                    }
                    showError('Не удалось проверить пароль. Проверьте соединение и повторите.');
                })
                .then(function() {
                    if (seq !== confirmSeq) {
                        return;
                    }
                    isChecking = false;
                    submitBtn.disabled = false;
                    submitBtn.classList.remove('opacity-60');
                });
        });
    }

    // ===== 3. МОБИЛЬНЫЙ БУРГЕР-МЕНЮ =====
    function initBurgerMenu() {
        var burgerBtn = document.getElementById('js-burger-trigger');
        var burgerIcon = document.getElementById('js-burger-icon');
        var sidebar = document.getElementById('js-admin-sidebar');
        var backdrop = document.getElementById('js-sidebar-backdrop');

        if (!burgerBtn || !sidebar || !backdrop || !burgerIcon) {
            return;
        }

        function toggleSidebar() {
            var isOpen = sidebar.classList.toggle('active');
            backdrop.classList.toggle('active', isOpen);

            burgerIcon.className = isOpen ? 'icon-x text-xl' : 'icon-menu text-xl';
        }

        burgerBtn.addEventListener('click', toggleSidebar);
        backdrop.addEventListener('click', toggleSidebar);
    }

    // ===== 4. АККОРДЕОН В САЙДБАРЕ =====
    function initSidebarAccordion() {
        var menuGroups = document.querySelectorAll('.sidebar-menu-group');

        menuGroups.forEach(function(group) {
            var trigger = group.querySelector('.js-group-trigger');

            if (!trigger) {
                return;
            }

            // Если группа активна — открываем
            if (group.classList.contains('is-active-group')) {
                group.classList.add('open');
            }

            trigger.addEventListener('click', function() {
                group.classList.toggle('open');
            });
        });
    }

    // ===== 5. СВОРАЧИВАНИЕ САЙДБАРА (ДЕСКТОП) =====
    function initSidebarCollapse() {
        var root = document.documentElement;
        var toggleBtn = document.getElementById('js-sidebar-collapse');
        var icon = document.getElementById('js-sidebar-collapse-icon');
        var sidebar = document.getElementById('js-admin-sidebar');
        var storageKey = 'admin-sidebar-collapsed';

        if (!toggleBtn || !icon || !sidebar) {
            return;
        }

        var isCollapsed = root.classList.contains('admin-sidebar-collapsed');
        var desktopQuery = window.matchMedia('(min-width: 768px)');

        // В узкой колонке нет подписей — переносим их в title как подсказки.
        // На мобилке подписи видны, там title не нужен.
        function syncLinkTitles(collapsed) {
            var links = sidebar.querySelectorAll('.sidebar-menu-link');
            var useTitles = collapsed && desktopQuery.matches;

            links.forEach(function (link) {
                if (!useTitles) {
                    link.removeAttribute('title');
                    return;
                }

                var label = link.querySelector('span:not([class^="icon-"])');
                var text = label ? label.textContent.trim() : '';

                if (text) {
                    link.setAttribute('title', text);
                }
            });
        }

        function applyState(collapsed) {
            root.classList.toggle('admin-sidebar-collapsed', collapsed);
            icon.className = collapsed ? 'icon-panel-left-open' : 'icon-panel-left-close';
            toggleBtn.title = collapsed ? 'Развернуть меню' : 'Свернуть меню';
            toggleBtn.setAttribute('aria-label', toggleBtn.title);
            toggleBtn.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
            syncLinkTitles(collapsed);
        }

        applyState(isCollapsed);

        toggleBtn.addEventListener('click', function () {
            isCollapsed = !root.classList.contains('admin-sidebar-collapsed');
            applyState(isCollapsed);

            try {
                localStorage.setItem(storageKey, isCollapsed ? '1' : '0');
            } catch (e) {}
        });

        // При переходе через 768px подсказки пора убрать или вернуть.
        function handleBreakpointChange() {
            syncLinkTitles(root.classList.contains('admin-sidebar-collapsed'));
        }
        if (desktopQuery.addEventListener) {
            desktopQuery.addEventListener('change', handleBreakpointChange);
        } else if (desktopQuery.addListener) {
            desktopQuery.addListener(handleBreakpointChange);
        }
    }

    // ===== 6. ТЁМНАЯ ТЕМА =====
    function initThemeToggle() {
        var storageKey = 'admin-theme';
        var toggleBtn = document.getElementById('js-theme-toggle');
        var icon = document.getElementById('js-theme-icon');

        function getCurrentTheme() {
            return localStorage.getItem(storageKey) || 'light';
        }

        function setTheme(theme) {
            document.documentElement.setAttribute('data-theme', theme);
            localStorage.setItem(storageKey, theme);

            if (icon) {
                icon.className = theme === 'dark' ? 'icon-sun text-lg' : 'icon-moon text-lg';
            }
        }

        function toggleTheme() {
            var current = getCurrentTheme();
            setTheme(current === 'light' ? 'dark' : 'light');
        }

        // Инициализация
        setTheme(getCurrentTheme());

        if (toggleBtn) {
            toggleBtn.addEventListener('click', toggleTheme);
        }
    }

    // ===== 7. ТАЙМЕР СЕССИИ =====
    function initSessionTimer() {
        var notice = document.getElementById('js-session-notice');
        if (!notice) {
            return;
        }

        var countdownEl = notice.querySelector('[data-session-countdown]');
        var extendBtn = notice.querySelector('.js-session-extend');

        var lifetime = parseInt(notice.getAttribute('data-lifetime'), 10) || 0;
        var warnAt = parseInt(notice.getAttribute('data-warn'), 10) || 0;
        var pingUrl = notice.getAttribute('data-ping-url') || 'index.php?ajax=session_ping';
        var loginUrl = notice.getAttribute('data-login-url') || 'index.php?msg=timeout';

        if (lifetime <= 0) {
            return;
        }

        var deadline = Date.now() + lifetime * 1000;
        var lastPingAt = Date.now();
        var throttleMs = Math.max(15, Math.min(60, Math.floor(lifetime / 4))) * 1000;
        var lastActivityAt = 0;
        var pingInFlight = false;
        var zeroRequested = false;
        var zeroRetryAt = 0;
        var redirecting = false;

        function formatTime(seconds) {
            if (seconds < 0) {
                seconds = 0;
            }
            var minutes = Math.floor(seconds / 60);
            var rest = seconds % 60;
            return (minutes < 10 ? '0' : '') + minutes + ':' + (rest < 10 ? '0' : '') + rest;
        }

        function remainingSeconds() {
            return Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
        }

        function showNotice() {
            notice.classList.remove('hidden');
        }

        function hideNotice() {
            notice.classList.add('hidden');
        }

        function isNoticeVisible() {
            return !notice.classList.contains('hidden');
        }

        function redirectToLogin() {
            if (redirecting) {
                return;
            }
            redirecting = true;
            window.location.href = loginUrl;
        }

        function updateCountdown() {
            if (redirecting) {
                return;
            }

            var left = remainingSeconds();

            if (countdownEl) {
                countdownEl.textContent = formatTime(left);
            }

            if (left <= warnAt) {
                showNotice();
            }

            if (left <= 0 && !zeroRequested && Date.now() >= zeroRetryAt) {
                zeroRequested = true;
                ping(true, 0);
            }
        }

        function resetTimer(seconds, newLifetime, newWarn) {
            if (typeof newLifetime === 'number' && newLifetime > 0) {
                lifetime = newLifetime;
                throttleMs = Math.max(15, Math.min(60, Math.floor(lifetime / 4))) * 1000;
            }

            if (typeof newWarn === 'number' && newWarn > 0) {
                warnAt = newWarn;
            }

            var base = (typeof seconds === 'number' && seconds > 0) ? seconds : lifetime;
            deadline = Date.now() + base * 1000;
            lastPingAt = Date.now();
            zeroRequested = false;
            zeroRetryAt = 0;
            hideNotice();
            updateCountdown();
        }

        function ping(force, minIntervalMs) {
            if (pingInFlight || redirecting) {
                return;
            }

            var now = Date.now();
            var minInterval = force ? (minIntervalMs || 0) : throttleMs;
            if ((now - lastPingAt) < minInterval) {
                return;
            }

            pingInFlight = true;
            lastPingAt = now;

            var requestUrl = pingUrl + (pingUrl.indexOf('?') === -1 ? '?' : '&') + '_ts=' + now;

            fetch(requestUrl, {
                method: 'GET',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(function(response) {
                    if (response.redirected || response.status === 401) {
                        redirectToLogin();
                        return null;
                    }
                    if (!response.ok) {
                        throw new Error('session ping failed');
                    }
                    return response.json();
                })
                .then(function(data) {
                    if (!data) {
                        return;
                    }
                    if (!data.ok) {
                        redirectToLogin();
                        return;
                    }
                    resetTimer(data.remaining, data.lifetime, data.warn);
                })
                .catch(function() {
                    // Сеть или сервер недоступны: не выкидываем сразу, повторим через 5 секунд.
                    zeroRequested = false;
                    zeroRetryAt = Date.now() + 5000;
                    updateCountdown();
                })
                .then(function() {
                    pingInFlight = false;
                });
        }

        function onActivity() {
            if (redirecting) {
                return;
            }

            var now = Date.now();
            if (now - lastActivityAt < 1000) {
                return;
            }
            lastActivityAt = now;

            // Пока предупреждение видно, продлеваем сразу (но не чаще раза в 3 секунды).
            ping(isNoticeVisible(), 3000);
        }

        ['pointerdown', 'keydown', 'wheel', 'touchstart', 'mousemove', 'scroll'].forEach(function(eventName) {
            document.addEventListener(eventName, onActivity, { passive: true });
        });

        // Вернулись в скрытую вкладку — синхронизируемся с сервером: таймаут мог
        // измениться в другой вкладке, а сессия — истечь без нас.
        document.addEventListener('visibilitychange', function() {
            if (document.hidden || redirecting) {
                return;
            }
            updateCountdown();
            ping(true, 0);
        });

        // Страница восстановлена из bfcache (кнопка «Назад») — отсчёт мог устареть.
        window.addEventListener('pageshow', function(event) {
            if (event.persisted) {
                updateCountdown();
                ping(true, 0);
            }
        });

        if (extendBtn) {
            extendBtn.addEventListener('click', function() {
                ping(true, 0);
            });
        }

        // Любой успешный same-origin AJAX к index.php тоже обновил last_activity.
        var nativeFetch = window.fetch;
        if (typeof nativeFetch === 'function') {
            window.fetch = function() {
                var args = arguments;
                return nativeFetch.apply(window, args).then(function(response) {
                    try {
                        if (response && response.ok && !response.redirected) {
                            var responseUrl = response.url || '';
                            if (responseUrl && responseUrl.indexOf('index.php') !== -1) {
                                resetTimer(lifetime);
                            }
                        }
                    } catch (e) {
                        // Таймер продолжит работать по расписанию.
                    }
                    return response;
                });
            };
        }

        updateCountdown();
        window.setInterval(updateCountdown, 1000);
    }

    // ===== 9. ПОИСК ПО АДМИНКЕ (Ctrl+K) =====
    function initAdminSearch() {
        var trigger = document.getElementById('js-admin-search-trigger');
        var modal = document.getElementById('js-admin-search');
        var input = document.getElementById('js-admin-search-input');
        var results = document.getElementById('js-admin-search-results');

        if (!trigger || !modal || !input || !results) {
            return;
        }

        var RECENT_KEY = 'alpin_admin_search_recent';
        var RECENT_LIMIT = 6;

        var items = [];
        var activeIndex = -1;
        var requestSeq = 0;
        var timer = null;
        var lastQuery = '';
        var currentQuery = '';

        function isOpen() {
            return !modal.classList.contains('hidden');
        }

        function readRecent() {
            try {
                var raw = window.localStorage.getItem(RECENT_KEY);
                var list = raw ? JSON.parse(raw) : [];

                if (!Array.isArray(list)) {
                    return [];
                }

                return list.filter(function(entry) {
                    return entry && typeof entry === 'object' && entry.url && entry.title;
                });
            } catch (error) {
                return [];
            }
        }

        function writeRecent(list) {
            try {
                window.localStorage.setItem(RECENT_KEY, JSON.stringify(list));
            } catch (error) {
                // Приватный режим или переполненное хранилище: поиск работает без истории.
            }
        }

        function remember(item) {
            if (!item || !item.url || !item.title) {
                return;
            }

            var list = readRecent().filter(function (entry) {
                return entry && entry.url !== item.url;
            });

            list.unshift({
                type: item.type || 'page',
                title: item.title,
                subtitle: item.subtitle || '',
                snippet: '',
                url: item.url,
                icon: item.icon || 'icon-file-text',
                status: item.status || '',
                target: item.target || ''
            });

            writeRecent(list.slice(0, RECENT_LIMIT));
        }

        function clearRecent() {
            writeRecent([]);
        }

        function showRecent() {
            var list = readRecent();

            if (!list.length) {
                items = [];
                renderMessage('Введите хотя бы 2 символа');
                return;
            }

            items = list;
            renderList(list, 'Недавние', true);
        }

        function open() {
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            input.value = '';
            lastQuery = '';
            currentQuery = '';
            items = [];
            activeIndex = -1;
            showRecent();
            window.setTimeout(function() {
                input.focus();
            }, 30);
        }

        function close() {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
            // Ответы в полёте больше не нужны.
            requestSeq++;
            if (timer) {
                window.clearTimeout(timer);
                timer = null;
            }
        }

        function renderMessage(text) {
            results.innerHTML = '';
            activeIndex = -1;
            var box = document.createElement('div');
            box.className = 'px-4 py-8 text-center text-sm text-slate-400';
            box.textContent = text;
            results.appendChild(box);
        }

        function statusLabel(status) {
            if (status === 'published') {
                return 'Опубликована';
            }
            if (status === 'draft') {
                return 'Черновик';
            }
            return status;
        }

        function getLinks() {
            return results.querySelectorAll('.js-admin-search-item');
        }

        function setActive(index) {
            var links = getLinks();

            if (!links.length) {
                activeIndex = -1;
                return;
            }

            if (index < 0) {
                index = links.length - 1;
            }
            if (index >= links.length) {
                index = 0;
            }

            for (var i = 0; i < links.length; i++) {
                links[i].classList.remove('bg-slate-100');
            }

            activeIndex = index;
            links[activeIndex].classList.add('bg-slate-100');
            links[activeIndex].scrollIntoView({ block: 'nearest' });
        }

        function move(delta) {
            if (!getLinks().length) {
                return;
            }
            setActive(activeIndex + delta);
        }

        // Подсветка совпадения: только текстовые узлы, без innerHTML.
        function appendHighlight(parent, text, query) {
            var value = String(text || '');
            var needle = String(query || '');

            if (!needle) {
                parent.appendChild(document.createTextNode(value));
                return;
            }

            var lowerValue = value.toLowerCase();
            var lowerNeedle = needle.toLowerCase();
            var from = 0;
            var found = lowerValue.indexOf(lowerNeedle);

            if (found === -1) {
                parent.appendChild(document.createTextNode(value));
                return;
            }

            while (found !== -1) {
                if (found > from) {
                    parent.appendChild(document.createTextNode(value.slice(from, found)));
                }

                var mark = document.createElement('mark');
                mark.className = 'bg-amber-100 text-slate-800 rounded-sm px-0.5';
                mark.textContent = value.slice(found, found + needle.length);
                parent.appendChild(mark);

                from = found + needle.length;
                found = lowerValue.indexOf(lowerNeedle, from);
            }

            if (from < value.length) {
                parent.appendChild(document.createTextNode(value.slice(from)));
            }
        }

        function appendHeader(title, clearable) {
            var header = document.createElement('div');
            header.className = 'flex items-center justify-between px-3 pt-3 pb-1';

            var label = document.createElement('div');
            label.className = 'text-[10px] font-bold uppercase tracking-wider text-slate-400';
            label.textContent = title;
            header.appendChild(label);

            if (clearable) {
                var clear = document.createElement('button');
                clear.type = 'button';
                clear.className = 'js-admin-search-clear text-[10px] font-bold text-slate-400 hover:text-rose-500 transition-colors cursor-pointer';
                clear.textContent = 'Очистить';
                header.appendChild(clear);
            }

            results.appendChild(header);
        }

        // Ссылка из выдачи или localStorage: опасные схемы не открываем.
        function safeUrl(url) {
            var value = String(url || '').trim();

            if (/^(javascript|data|vbscript):/i.test(value)) {
                return '';
            }

            return value;
        }

        function buildItem(item) {
            var href = safeUrl(item.url);

            if (href === '') {
                return null;
            }

            var link = document.createElement('a');
            link.href = href;
            link.className = 'js-admin-search-item flex items-start gap-3 px-3 py-2.5 rounded-xl text-slate-600 hover:bg-slate-50 transition-colors';
            link.__adminSearchItem = item;

            if (item.target === '_blank') {
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
            }

            var icon = document.createElement('span');
            icon.className = (item.icon || 'icon-file-text') + ' text-base text-slate-400 mt-0.5';
            link.appendChild(icon);

            var text = document.createElement('span');
            text.className = 'min-w-0 flex-1';

            var title = document.createElement('span');
            title.className = 'block text-sm font-bold text-slate-700 truncate';
            appendHighlight(title, item.title, currentQuery);
            text.appendChild(title);

            if (item.subtitle) {
                var subtitle = document.createElement('span');
                subtitle.className = 'block text-xs text-slate-400 truncate';
                appendHighlight(subtitle, item.subtitle, currentQuery);
                text.appendChild(subtitle);
            }

            if (item.snippet) {
                var snippet = document.createElement('span');
                snippet.className = 'block text-xs text-slate-500 mt-1 line-clamp-2';
                appendHighlight(snippet, item.snippet, currentQuery);
                text.appendChild(snippet);
            }

            link.appendChild(text);

            if (item.type === 'page' && item.status) {
                var badge = document.createElement('span');
                var published = item.status === 'published';
                badge.className = 'text-[10px] font-bold px-2 py-0.5 rounded-full border ' + (published
                    ? 'bg-emerald-50 text-emerald-600 border-emerald-100'
                    : 'bg-amber-50 text-amber-600 border-amber-100');
                badge.textContent = statusLabel(item.status);
                link.appendChild(badge);
            }

            return link;
        }

        function appendItem(item) {
            var link = buildItem(item);

            if (link) {
                results.appendChild(link);
            }
        }

        function renderList(list, forcedTitle, clearable) {
            results.innerHTML = '';
            activeIndex = -1;

            if (!list.length) {
                renderMessage('Ничего не найдено');
                return;
            }

            if (forcedTitle) {
                appendHeader(forcedTitle, !!clearable);
                list.forEach(function(item) {
                    appendItem(item);
                });
                setActive(0);
                return;
            }

            var groups = [
                { type: 'page', title: 'Страницы' },
                { type: 'setting', title: 'Настройки' },
                { type: 'action', title: 'Действия' },
                { type: 'tab', title: 'Вкладки' }
            ];

            groups.forEach(function(group) {
                var groupItems = list.filter(function(item) {
                    return item.type === group.type;
                });

                if (!groupItems.length) {
                    return;
                }

                appendHeader(group.title, false);
                groupItems.forEach(function(item) {
                    appendItem(item);
                });
            });

            setActive(0);
        }

        function search(query) {
            var seq = ++requestSeq;

            fetch('index.php?ajax=admin_search&q=' + encodeURIComponent(query), {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            }).then(function(response) {
                return response.json();
            }).then(function(data) {
                if (seq !== requestSeq) {
                    return;
                }

                if (!data || !data.ok) {
                    renderMessage('Не удалось выполнить поиск');
                    return;
                }

                items = data.items || [];
                renderList(items, '', false);
            }).catch(function() {
                if (seq !== requestSeq) {
                    return;
                }

                items = [];
                renderMessage('Не удалось выполнить поиск');
            });
        }

        input.addEventListener('input', function() {
            var query = input.value.trim();
            currentQuery = query;

            if (timer) {
                window.clearTimeout(timer);
                timer = null;
            }

            if (query.length < 2) {
                requestSeq++;
                items = [];
                lastQuery = '';

                if (query === '') {
                    showRecent();
                } else {
                    renderMessage('Введите ещё 1 символ');
                }

                return;
            }

            if (query === lastQuery) {
                return;
            }
            lastQuery = query;

            timer = window.setTimeout(function() {
                search(query);
            }, 160);
        });

        input.addEventListener('keydown', function(event) {
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                move(1);
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                move(-1);
            } else if (event.key === 'Enter') {
                event.preventDefault();
                var links = getLinks();
                if (activeIndex >= 0 && links[activeIndex]) {
                    // click, а не location: так работает target="_blank".
                    links[activeIndex].click();
                }
            } else if (event.key === 'Escape') {
                event.preventDefault();
                close();
            }
        });

        trigger.addEventListener('click', function() {
            open();
        });

        modal.addEventListener('click', function(event) {
            if (event.target === modal) {
                close();
            }
        });

        results.addEventListener('click', function(event) {
            var clear = event.target.closest ? event.target.closest('.js-admin-search-clear') : null;

            if (clear) {
                event.preventDefault();
                clearRecent();
                items = [];
                showRecent();
                return;
            }

            var link = event.target.closest ? event.target.closest('.js-admin-search-item') : null;

            if (link && link.__adminSearchItem) {
                remember(link.__adminSearchItem);
            }
        });

        results.addEventListener('mousemove', function(event) {
            var link = event.target.closest ? event.target.closest('.js-admin-search-item') : null;

            if (!link) {
                return;
            }

            var links = getLinks();
            var index = Array.prototype.indexOf.call(links, link);

            if (index >= 0 && index !== activeIndex) {
                setActive(index);
            }
        });

        document.addEventListener('keydown', function(event) {
            if ((event.ctrlKey || event.metaKey) && (event.key === 'k' || event.key === 'K')) {
                event.preventDefault();
                if (isOpen()) {
                    input.focus();
                } else {
                    open();
                }
                return;
            }

            if (event.key === 'Escape' && isOpen()) {
                close();
            }
        });
    }

    // ===== СЧЁТЧИКИ СИМВОЛОВ ДЛЯ SEO-ПОЛЕЙ =====
    // Лимиты совпадают с SEO-аудитом: Title до 60, Description до 160.
    // Работает в редакторе страницы и в настройках сайта; повторный запуск
    // main.js (страница подключает его сама) не вешает второй обработчик.
    function initSeoCounters() {
        var counters = document.querySelectorAll('.js-seo-counter');
        if (!counters.length) {
            return;
        }

        counters.forEach(function(counter) {
            if (counter.getAttribute('data-seo-counter-init') === '1') {
                return;
            }

            var fieldName = counter.getAttribute('data-field');
            var max = parseInt(counter.getAttribute('data-max'), 10);
            var field = fieldName ? document.querySelector('[name="' + fieldName + '"]') : null;
            if (!field || !max) {
                return;
            }

            function update() {
                var length = Array.from(field.value || '').length;
                counter.textContent = length + ' / ' + max;
                var over = length > max;
                counter.classList.toggle('text-rose-500', over);
                counter.classList.toggle('font-semibold', over);
            }

            field.addEventListener('input', update);
            update();
            counter.setAttribute('data-seo-counter-init', '1');
        });
    }

    /**
     * Сохранение формы по Ctrl+S / Cmd+S и защита от ухода
     * с несохранёнными изменениями.
     *
     * Работает только с формами, помеченными `data-save-guard`.
     * Индикатор — `.js-unsaved-indicator` внутри формы.
     */
    function initFormSaveGuard() {
        var forms = document.querySelectorAll('form[data-save-guard]');
        if (!forms.length) {
            return;
        }

        Array.prototype.forEach.call(forms, function (form) {
            var indicator = form.querySelector('.js-unsaved-indicator');
            var dirty = false;

            function setDirty(value) {
                dirty = value;
                if (indicator) {
                    indicator.classList.toggle('hidden', !value);
                }
            }

            form.addEventListener('input', function () {
                setDirty(true);
            });

            form.addEventListener('change', function () {
                setDirty(true);
            });

            // Отправка началась — форма больше не «грязная», в том числе
            // при программном form.submit() после генерации slug.
            form.addEventListener('submit', function () {
                setDirty(false);
            });

            // Осознанный отказ от правок (например, кнопка «Отмена»):
            // снимает защиту от ухода без запроса.
            form.addEventListener('alpin:form-clean', function () {
                setDirty(false);
            });

            window.addEventListener('beforeunload', function (event) {
                if (!dirty) {
                    return;
                }
                event.preventDefault();
                event.returnValue = '';
                return '';
            });
        });

        // Ctrl+S / Cmd+S — отправка активной формы.
        document.addEventListener('keydown', function (event) {
            if (!(event.ctrlKey || event.metaKey)) {
                return;
            }
            if (String(event.key).toLowerCase() !== 's') {
                return;
            }

            var target = event.target;
            if (target && target.closest && target.closest('.ace_editor')) {
                return; // в редакторе кода не перехватываем
            }
            if (document.querySelector('.modal-backdrop-fixed.active, .zoom-modal-backdrop.active')) {
                return; // открыта модалка — сохранять страницу рано
            }

            var form = document.querySelector('form[data-save-guard]');
            if (!form) {
                return;
            }

            event.preventDefault();
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        });
    }

    // ===== ИНИЦИАЛИЗАЦИЯ =====
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function() {
            initLoginToggle();
            initSecurityCheck();
            initSecurityConfirm();
            initBurgerMenu();
            initSidebarAccordion();
            initSidebarCollapse();
            initThemeToggle();
            initSessionTimer();
            initAdminSearch();
            initSeoCounters();
            initFormSaveGuard();
        });
    } else {
        initLoginToggle();
        initSecurityCheck();
        initSecurityConfirm();
        initBurgerMenu();
        initSidebarAccordion();
        initSidebarCollapse();
        initThemeToggle();
        initSessionTimer();
        initAdminSearch();
        initSeoCounters();
        initFormSaveGuard();
    }

})();