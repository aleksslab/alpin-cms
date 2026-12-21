/**
 * Сниппеты для ACE-редакторов админки.
 *
 * Общий набор заготовок HTML и PHP/шаблонов. Панель «Сниппеты» вставляется
 * перед контейнером редактора и вставляет выбранный фрагмент в позицию курсора.
 * Текст с маркером {{cursor}} вставляет фрагмент и переносит курсор на место маркера.
 */
(function () {
    'use strict';

    var GROUPS = {
        html: {
            title: 'HTML',
            items: [
                {
                    id: 'section',
                    title: 'Секция-обёртка',
                    value: '<section class="py-12">\n    {{cursor}}\n</section>'
                },
                {
                    id: 'grid-2',
                    title: 'Сетка в 2 колонки',
                    value: '<div class="grid grid-cols-1 md:grid-cols-2 gap-6">\n    <div>\n        {{cursor}}\n    </div>\n    <div>\n    </div>\n</div>'
                },
                {
                    id: 'grid-3',
                    title: 'Сетка в 3 колонки',
                    value: '<div class="grid grid-cols-1 md:grid-cols-3 gap-6">\n    <div>\n        {{cursor}}\n    </div>\n    <div>\n    </div>\n    <div>\n    </div>\n</div>'
                },
                {
                    id: 'card',
                    title: 'Карточка',
                    value: '<div class="bg-white rounded-xl shadow-sm border border-slate-200 p-6">\n    <h3 class="text-lg font-bold mb-2">Заголовок</h3>\n    <p class="text-slate-600">{{cursor}}</p>\n</div>'
                },
                {
                    id: 'button-link',
                    title: 'Кнопка-ссылка',
                    value: '<a href="{{cursor}}" class="inline-block px-6 py-3 rounded-lg bg-[var(--primary-color)] text-white font-semibold hover:opacity-90 transition">\n    Подробнее\n</a>'
                },
                {
                    id: 'image',
                    title: 'Изображение (lazy)',
                    value: '<img src="images/photo.jpg" alt="Описание" loading="lazy" decoding="async" class="w-full h-auto rounded-lg">'
                },
                {
                    id: 'accordion',
                    title: 'Аккордеон (details)',
                    value: '<details class="border border-slate-200 rounded-lg p-4">\n    <summary class="font-semibold cursor-pointer">Заголовок</summary>\n    <p class="mt-2 text-slate-600">{{cursor}}</p>\n</details>'
                },
                {
                    id: 'video',
                    title: 'Видео (iframe)',
                    value: '<iframe src="https://www.youtube.com/embed/VIDEO_ID" title="Видео" loading="lazy" allowfullscreen class="w-full aspect-video rounded-lg"></iframe>'
                }
            ]
        },
        php: {
            title: 'PHP / шаблоны',
            items: [
                {
                    id: 'render-module',
                    title: 'Модуль: render_module()',
                    value: '<?php echo render_module(\'hero\', [\'title\' => \'{{cursor}}\']); ?>'
                },
                {
                    id: 'media-image',
                    title: 'Изображение: mediaImageSrc()',
                    value: '<img src="<?php echo e(mediaImageSrc(\'images/photo.jpg\')); ?>" <?php echo mediaLazyAttrs(); ?>alt="Описание">'
                },
                {
                    id: 'safe-url',
                    title: 'Ссылка: safeUrl()',
                    value: '<a href="<?php echo e(safeUrl(\'{{cursor}}\')); ?>">Ссылка</a>'
                }
            ]
        }
    };

    /**
     * Вставляет сниппет в редактор и ставит курсор на место {{cursor}}.
     *
     * @param {Object} editor Экземпляр ACE
     * @param {string} value  Текст сниппета
     */
    function insertSnippet(editor, value) {
        var marker = '{{cursor}}';
        var index = value.indexOf(marker);

        if (index === -1) {
            editor.insert(value);
            return;
        }

        var text = value.replace(marker, '');
        var pos = editor.getCursorPosition();
        editor.session.insert(pos, text);

        var before = text.slice(0, index).split('\n');
        var row = pos.row + before.length - 1;
        var col = before.length === 1 ? pos.column + before[0].length : before[before.length - 1].length;

        editor.selection.clearSelection();
        editor.navigateTo(row, col);
    }

    /**
     * Закрывает меню сниппетов.
     *
     * @param {HTMLElement} root Корневой элемент панели
     */
    function closeMenu(root) {
        if (!root) {
            return;
        }
        root.classList.remove('is-open');
        var menu = root.querySelector('.ace-snippets-menu');
        var toggle = root.querySelector('.ace-snippets-toggle');
        if (menu) {
            menu.hidden = true;
        }
        if (toggle) {
            toggle.setAttribute('aria-expanded', 'false');
        }
    }

    /**
     * Закрывает все открытые меню сниппетов.
     */
    function closeAllMenus() {
        document.querySelectorAll('.ace-snippets.is-open').forEach(function (root) {
            closeMenu(root);
        });
    }

    /**
     * Добавляет панель сниппетов перед контейнером редактора.
     *
     * @param {Object}         editor    Экземпляр ACE
     * @param {HTMLElement}    anchor    Контейнер, перед которым вставить панель
     * @param {string|string[]} groupKeys Ключи групп: 'html', 'php'
     */
    function attach(editor, anchor, groupKeys) {
        if (!editor || !anchor || typeof editor.insert !== 'function') {
            return;
        }
        if (editor.__alpinSnippetsAttached) {
            return;
        }
        if (anchor.getAttribute('data-ace-snippets-attached') === '1') {
            return;
        }

        if (typeof groupKeys === 'string') {
            groupKeys = [groupKeys];
        }
        if (!groupKeys || !groupKeys.length) {
            return;
        }

        var visibleGroups = [];
        groupKeys.forEach(function (key) {
            if (GROUPS[key]) {
                visibleGroups.push(GROUPS[key]);
            }
        });
        if (!visibleGroups.length) {
            return;
        }

        editor.__alpinSnippetsAttached = true;
        anchor.setAttribute('data-ace-snippets-attached', '1');

        var root = document.createElement('div');
        root.className = 'ace-snippets';

        var toggle = document.createElement('button');
        toggle.type = 'button';
        toggle.className = 'ace-snippets-toggle';
        toggle.setAttribute('aria-expanded', 'false');
        toggle.innerHTML = '<span class="icon-chevron-down text-xs"></span><span>Сниппеты</span>';

        var menu = document.createElement('div');
        menu.className = 'ace-snippets-menu';
        menu.hidden = true;

        visibleGroups.forEach(function (group) {
            var title = document.createElement('div');
            title.className = 'ace-snippets-group-title';
            title.textContent = group.title;
            menu.appendChild(title);

            group.items.forEach(function (item) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'ace-snippets-item';
                btn.textContent = item.title;
                btn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    insertSnippet(editor, item.value);
                    closeMenu(root);
                    editor.focus();
                });
                menu.appendChild(btn);
            });
        });

        toggle.addEventListener('click', function (e) {
            e.stopPropagation();
            var isOpen = root.classList.contains('is-open');
            closeAllMenus();
            if (!isOpen) {
                root.classList.add('is-open');
                menu.hidden = false;
                toggle.setAttribute('aria-expanded', 'true');
            }
        });

        root.appendChild(toggle);
        root.appendChild(menu);
        anchor.parentNode.insertBefore(root, anchor);
    }

    // Автоподключение к редактору блока «Текст»: модуль создаёт ACE
    // динамически при открытии настроек, поэтому следим за DOM.
    function checkTextEditor() {
        var editors = window.aceEditors;
        if (!editors || !editors['text-editor']) {
            return;
        }
        var editor = editors['text-editor'];
        if (!editor || !editor.container || !document.body.contains(editor.container)) {
            return;
        }
        attach(editor, editor.container, ['html']);
    }

    var checkScheduled = false;
    function scheduleTextEditorCheck() {
        if (checkScheduled) {
            return;
        }
        checkScheduled = true;
        window.setTimeout(function () {
            checkScheduled = false;
            checkTextEditor();
        }, 50);
    }

    function startTextEditorObserver() {
        checkTextEditor();
        if (typeof MutationObserver === 'undefined' || !document.body) {
            return;
        }
        var observer = new MutationObserver(scheduleTextEditorCheck);
        observer.observe(document.body, { childList: true, subtree: true });
    }

    // Закрытие меню по клику вне панели и по Escape.
    document.addEventListener('click', function (e) {
        document.querySelectorAll('.ace-snippets.is-open').forEach(function (root) {
            if (!root.contains(e.target)) {
                closeMenu(root);
            }
        });
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            closeAllMenus();
        }
    });

    window.AlpinAceSnippets = {
        groups: GROUPS,
        attach: attach
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', startTextEditorObserver);
    } else {
        startTextEditorObserver();
    }
})();
