/**
 * Переопределения: поиск по списку и ace-редактор.
 */
(function () {
    'use strict';

    // ===== ПОИСК ПО СПИСКУ =====
    var search = document.getElementById('ov-search');

    if (search) {
        var rows = document.querySelectorAll('[data-override-row]');
        var sections = document.querySelectorAll('[data-override-section]');

        var applyFilter = function () {
            var q = search.value.trim().toLowerCase();

            rows.forEach(function (row) {
                var haystack = row.getAttribute('data-search') || '';
                var hit = q === '' || haystack.indexOf(q) !== -1;
                row.classList.toggle('hidden', !hit);
            });

            sections.forEach(function (section) {
                var visible = section.querySelectorAll('[data-override-row]:not(.hidden)').length;
                section.classList.toggle('hidden', q !== '' && visible === 0);
                if (q !== '' && visible > 0) {
                    section.open = true;
                }
            });
        };

        search.addEventListener('input', applyFilter);
    }

    // ===== НАВИГАЦИЯ ПО ИЗМЕНЕНИЯМ DIFF =====
    var diffViews = document.querySelectorAll('[data-diff-view]');
    var diffPrev = document.querySelector('[data-diff-prev]');
    var diffNext = document.querySelector('[data-diff-next]');
    var diffCounter = document.querySelector('[data-diff-counter]');

    if (diffViews.length && diffPrev && diffNext) {
        var currentHunk = -1;
        var lastDiffViewName = '';

        var activeDiffView = function () {
            for (var i = 0; i < diffViews.length; i++) {
                if (diffViews[i].offsetParent !== null) {
                    return diffViews[i];
                }
            }
            return diffViews[0];
        };

        var highlightHunk = function (view, idx, starts) {
            view.querySelectorAll('.diff-current').forEach(function (el) {
                el.classList.remove('diff-current');
            });

            var startEl = starts[idx];
            if (!startEl) {
                return;
            }
            var hunk = startEl.getAttribute('data-hunk');
            view.querySelectorAll('[data-hunk="' + hunk + '"]').forEach(function (el) {
                el.classList.add('diff-current');
            });
        };

        // Скроллим только внутреннюю область diff, не дёргая страницу.
        var scrollToHunk = function (startEl, smooth) {
            var box = startEl.closest('.ov-panel-scroll');
            if (!box) {
                startEl.scrollIntoView({
                    behavior: smooth ? 'smooth' : 'auto',
                    block: 'center'
                });
                return;
            }

            var boxRect = box.getBoundingClientRect();
            var elRect = startEl.getBoundingClientRect();
            var target = box.scrollTop + (elRect.top - boxRect.top)
                - (box.clientHeight / 2) + (elRect.height / 2);
            target = Math.max(0, target);

            if (smooth && typeof box.scrollTo === 'function') {
                box.scrollTo({ top: target, behavior: 'smooth' });
            } else {
                box.scrollTop = target;
            }
        };

        var goToHunk = function (idx, smooth) {
            var view = activeDiffView();
            var starts = view.querySelectorAll('[data-hunk-start]');
            if (!starts.length) {
                return;
            }
            if (idx < 0) {
                idx = starts.length - 1;
            }
            if (idx >= starts.length) {
                idx = 0;
            }
            currentHunk = idx;
            lastDiffViewName = view.getAttribute('data-diff-view') || '';
            highlightHunk(view, idx, starts);
            if (diffCounter) {
                diffCounter.textContent = (idx + 1) + ' / ' + starts.length;
            }
            scrollToHunk(starts[idx], smooth);
        };

        diffPrev.addEventListener('click', function () {
            goToHunk(currentHunk - 1, true);
        });
        diffNext.addEventListener('click', function () {
            goToHunk(currentHunk + 1, true);
        });

        // При переходе через брейкпоинт меняется видимый вид (мобила/сплит) —
        // перепозиционируем на текущий хунк.
        window.addEventListener('resize', function () {
            var view = activeDiffView();
            var name = view.getAttribute('data-diff-view') || '';
            if (name !== lastDiffViewName) {
                goToHunk(currentHunk < 0 ? 0 : currentHunk, false);
            }
        });

        // Сначала к первому изменению. load — чтобы Tailwind уже применил
        // классы видимости (xl:hidden / hidden xl:block) и offsetParent был верным.
        var initDiff = function () {
            window.setTimeout(function () {
                goToHunk(0, false);
            }, 0);
        };
        if (document.readyState === 'complete') {
            initDiff();
        } else {
            window.addEventListener('load', initDiff);
        }
    }

    // ===== ACE-РЕДАКТОР =====
    var editorEl = document.getElementById('override-editor');
    var textarea = document.getElementById('override-content');

    if (!editorEl || !textarea || typeof window.ace === 'undefined') {
        return;
    }

    textarea.classList.add('hidden');
    editorEl.classList.remove('hidden');

    var editor = window.ace.edit(editorEl);
    editor.setOptions({
        fontSize: '13px',
        showPrintMargin: false,
        highlightActiveLine: true
    });
    var mode = textarea.getAttribute('data-mode') || 'ace/mode/php';
    editor.session.setUseWrapMode(true);
    editor.session.setMode(mode);
    editor.setValue(textarea.value, -1);

    if (window.AlpinAceSnippets) {
        window.AlpinAceSnippets.attach(
            editor,
            editorEl.parentNode || editorEl,
            mode.indexOf('php') !== -1 ? ['html', 'php'] : ['html']
        );
    }

    editor.session.on('change', function () {
        textarea.value = editor.getValue();
    });

    var form = editorEl.closest('form');
    if (form) {
        form.addEventListener('submit', function () {
            textarea.value = editor.getValue();
        });
    }

    editor.resize();
})();
