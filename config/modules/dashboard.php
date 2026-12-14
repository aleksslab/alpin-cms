<?php
// --- config/modules/dashboard.php (обзорная вкладка и настройка виджетов) ---
if (!defined('APP_ROOT') || empty($_SESSION['admin_auth'])) {
    die('Доступ запрещен');
}

require_once __DIR__ . '/../core/dashboard.php';

$token = $_SESSION['csrf_token'] ?? '';
$dashboardWidgets = dashboard_available_widgets();
$dashboardLayout  = dashboard_get_layout();

$dashboardVisible = [];
foreach ($dashboardLayout as $dashboardWidgetId) {
    if (isset($dashboardWidgets[$dashboardWidgetId])) {
        $dashboardVisible[] = $dashboardWidgets[$dashboardWidgetId];
    }
}

$dashboardRest = [];
foreach ($dashboardWidgets as $dashboardWidgetId => $dashboardWidget) {
    if (!in_array($dashboardWidgetId, $dashboardLayout, true)) {
        $dashboardRest[] = $dashboardWidget;
    }
}
?>

<div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4 mb-6">
    <div>
        <h1 class="text-3xl font-bold text-slate-800 mb-2">Дашборд</h1>
        <p class="text-slate-500 text-sm">Короткая сводка по сайту. Виджеты можно добавлять, убирать и менять местами.</p>
    </div>

    <div class="flex flex-row gap-2 w-full lg:w-auto">
        <button type="button"
                class="js-dashboard-widgets-open flex-1 lg:flex-initial px-4 py-3 bg-white border border-slate-200 text-slate-700 font-bold rounded-xl hover:bg-slate-50 transition-all flex items-center justify-center gap-2 text-sm whitespace-nowrap">
            <span class="icon-layout-grid text-base"></span>
            <span>Виджеты</span>
        </button>
        <a href="?tab=pages&amp;action=create"
           class="flex-1 lg:flex-initial px-4 py-3 bg-[var(--primary-color)] text-white font-bold rounded-xl hover:bg-[var(--primary-dark)] transition-all shadow-lg shadow-[var(--primary-color)]/20 flex items-center justify-center gap-2 text-sm whitespace-nowrap">
            <span class="icon-plus text-base"></span>
            <span>Создать страницу</span>
        </a>
    </div>
</div>

<input type="hidden" id="dashboard-csrf" value="<?php echo e($token); ?>">

<?php if (empty($dashboardVisible)): ?>
    <div class="bg-white border border-dashed border-slate-300 rounded-2xl p-10 text-center">
        <span class="icon-layout-grid text-4xl block mb-4 text-slate-300"></span>
        <p class="text-lg font-semibold text-slate-600">На дашборде нет виджетов</p>
        <p class="text-sm text-slate-400 mt-2">Выберите, что показывать: страницы, заявки, кеш, задачи и блоки плагинов.</p>
        <button type="button"
                class="js-dashboard-widgets-open mt-5 px-5 py-2.5 bg-[var(--primary-color)] text-white text-sm font-bold rounded-xl hover:bg-[var(--primary-dark)] transition-all">
            Добавить виджеты
        </button>
    </div>
<?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
        <?php foreach ($dashboardVisible as $dashboardWidget): ?>
            <?php echo dashboard_render_widget($dashboardWidget); ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<!-- Модалка настройки виджетов -->
<div id="dashboard-widgets-modal"
     class="fixed inset-0 z-[70] hidden items-start justify-center bg-slate-900/50 px-4 py-8 overflow-y-auto"
     role="dialog" aria-modal="true" aria-labelledby="dashboard-widgets-title">
    <form id="dashboard-widgets-form" method="POST" action="index.php?tab=dashboard"
          class="w-full max-w-3xl bg-white rounded-2xl shadow-2xl overflow-hidden">
        <input type="hidden" name="csrf_token" value="<?php echo e($token); ?>">
        <input type="hidden" name="dashboard_save_widgets" value="1">
        <input type="hidden" name="widgets" id="dashboard-widgets-value" value="">

        <div class="flex items-center justify-between gap-3 px-5 py-4 border-b border-slate-100">
            <div>
                <h2 id="dashboard-widgets-title" class="text-base font-bold text-slate-800">Виджеты дашборда</h2>
                <p class="text-[11px] text-slate-400 mt-0.5">Стрелки меняют порядок, «Убрать» скрывает виджет.</p>
            </div>
            <button type="button" data-dashboard-close
                    class="w-8 h-8 rounded-lg flex items-center justify-center text-slate-400 hover:text-slate-700 hover:bg-slate-50 transition-colors cursor-pointer"
                    title="Закрыть" aria-label="Закрыть">
                <span class="icon-x text-lg"></span>
            </button>
        </div>

        <div class="p-5 grid grid-cols-1 md:grid-cols-2 gap-5 max-h-[65vh] overflow-y-auto">
            <div>
                <h3 class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-2">На дашборде</h3>
                <div id="dashboard-current-list" class="space-y-2">
                    <?php foreach ($dashboardVisible as $dashboardWidget): ?>
                        <?php echo dashboard_render_widget_row($dashboardWidget); ?>
                    <?php endforeach; ?>
                    <p id="dashboard-empty-current" class="hidden text-xs text-slate-400 py-4 text-center">
                        Пусто. Добавьте виджеты из списка справа.
                    </p>
                </div>
            </div>

            <div>
                <h3 class="text-[10px] font-bold uppercase tracking-wider text-slate-400 mb-2">Доступные</h3>
                <div id="dashboard-available-list" class="space-y-2">
                    <?php foreach ($dashboardRest as $dashboardWidget): ?>
                        <?php echo dashboard_render_widget_row($dashboardWidget); ?>
                    <?php endforeach; ?>
                    <p id="dashboard-empty-available" class="hidden text-xs text-slate-400 py-4 text-center">
                        Все доступные виджеты уже на дашборде.
                    </p>
                </div>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 px-5 py-4 border-t border-slate-100 bg-slate-50">
            <button type="submit" form="dashboard-reset-form"
                    onclick="return window.confirm('Вернуть стандартный набор виджетов? Текущая раскладка будет потеряна.');"
                    class="text-xs font-bold text-slate-500 hover:text-rose-600 transition-colors cursor-pointer">
                Сбросить к умолчанию
            </button>

            <div class="flex items-center gap-2">
                <button type="button" data-dashboard-close
                        class="px-4 py-2.5 bg-white border border-slate-200 text-slate-600 text-sm font-bold rounded-xl hover:bg-slate-50 transition-all cursor-pointer">
                    Отмена
                </button>
                <button type="submit"
                        class="px-5 py-2.5 bg-[var(--primary-color)] text-white text-sm font-bold rounded-xl hover:bg-[var(--primary-dark)] transition-all cursor-pointer">
                    Сохранить
                </button>
            </div>
        </div>
    </form>
</div>

<!-- Быстрое сохранение после «убрать» на карточке -->
<form id="dashboard-quick-form" method="POST" action="index.php?tab=dashboard" class="hidden">
    <input type="hidden" name="csrf_token" value="<?php echo e($token); ?>">
    <input type="hidden" name="dashboard_save_widgets" value="1">
    <input type="hidden" name="widgets" value="">
</form>

<!-- Сброс раскладки -->
<form id="dashboard-reset-form" method="POST" action="index.php?tab=dashboard" class="hidden">
    <input type="hidden" name="csrf_token" value="<?php echo e($token); ?>">
    <input type="hidden" name="dashboard_reset_widgets" value="1">
</form>

<script>
(function () {
    'use strict';

    function byId(id) {
        return document.getElementById(id);
    }

    function listRows(list) {
        return list ? Array.prototype.slice.call(list.querySelectorAll('.js-dashboard-widget-row')) : [];
    }

    function allRows() {
        return Array.prototype.slice.call(document.querySelectorAll('.js-dashboard-widget-row'));
    }

    function sync() {
        var current = byId('dashboard-current-list');
        var available = byId('dashboard-available-list');
        if (!current || !available) {
            return;
        }

        allRows().forEach(function (row) {
            var inCurrent = row.parentNode === current;
            var currentActions = row.querySelector('.js-dashboard-current-actions');
            var addActions = row.querySelector('.js-dashboard-add-actions');

            if (currentActions) {
                currentActions.classList.toggle('hidden', !inCurrent);
            }
            if (addActions) {
                addActions.classList.toggle('hidden', inCurrent);
            }
        });

        var emptyCurrent = byId('dashboard-empty-current');
        var emptyAvailable = byId('dashboard-empty-available');
        if (emptyCurrent) {
            emptyCurrent.classList.toggle('hidden', listRows(current).length > 0);
        }
        if (emptyAvailable) {
            emptyAvailable.classList.toggle('hidden', listRows(available).length > 0);
        }

        var value = byId('dashboard-widgets-value');
        if (value) {
            value.value = listRows(current).map(function (row) {
                return row.getAttribute('data-widget-id');
            }).join(',');
        }
    }

    function openModal() {
        var modal = byId('dashboard-widgets-modal');
        if (!modal) {
            return;
        }
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        sync();
    }

    function closeModal() {
        var modal = byId('dashboard-widgets-modal');
        if (!modal) {
            return;
        }
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    function moveRow(row, direction) {
        if (!row) {
            return;
        }

        var sibling = direction < 0 ? row.previousElementSibling : row.nextElementSibling;
        if (!sibling || !sibling.classList.contains('js-dashboard-widget-row')) {
            return;
        }

        if (direction < 0) {
            row.parentNode.insertBefore(row, sibling);
        } else {
            row.parentNode.insertBefore(sibling, row);
        }

        sync();
    }

    function quickRemove(id) {
        if (!id || !window.confirm('Убрать виджет с дашборда?')) {
            return;
        }

        var ids = Array.prototype.slice.call(document.querySelectorAll('[data-dashboard-card]'))
            .map(function (card) {
                return card.getAttribute('data-dashboard-card');
            })
            .filter(function (value) {
                return value && value !== id;
            });

        var form = byId('dashboard-quick-form');
        if (!form) {
            return;
        }

        var input = form.querySelector('input[name="widgets"]');
        if (input) {
            input.value = ids.join(',');
        }
        form.submit();
    }

    document.addEventListener('click', function (event) {
        var target = event.target;
        if (!target || !target.closest) {
            return;
        }

        var button = target.closest('button');
        if (!button) {
            if (target.id === 'dashboard-widgets-modal') {
                closeModal();
            }
            return;
        }

        if (button.classList.contains('js-dashboard-widgets-open')) {
            event.preventDefault();
            openModal();
            return;
        }

        if (button.hasAttribute('data-dashboard-close')) {
            event.preventDefault();
            closeModal();
            return;
        }

        if (button.hasAttribute('data-dashboard-remove')) {
            quickRemove(button.getAttribute('data-dashboard-remove'));
            return;
        }

        var row = button.closest('.js-dashboard-widget-row');
        if (!row) {
            return;
        }

        if (button.classList.contains('js-dashboard-add')) {
            var current = byId('dashboard-current-list');
            if (current) {
                current.appendChild(row);
                sync();
            }
            return;
        }

        if (button.classList.contains('js-dashboard-remove')) {
            var available = byId('dashboard-available-list');
            if (available) {
                available.appendChild(row);
                sync();
            }
            return;
        }

        if (button.classList.contains('js-dashboard-up')) {
            moveRow(row, -1);
        } else if (button.classList.contains('js-dashboard-down')) {
            moveRow(row, 1);
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape') {
            closeModal();
        }
    });

    var form = byId('dashboard-widgets-form');
    if (form) {
        form.addEventListener('submit', sync);
    }

    window.dashboardClearCache = function () {
        var tokenInput = byId('dashboard-csrf');
        if (!tokenInput) {
            return;
        }

        if (!window.confirm('Очистить кеш страниц?')) {
            return;
        }

        fetch('index.php?tab=dashboard', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: 'clear_cache=1&csrf_token=' + encodeURIComponent(tokenInput.value)
        })
        .then(function (response) { return response.json(); })
        .then(function (data) {
            if (data && data.success) {
                var sizeEl = byId('dashboard-cache-size');
                var assetsEl = byId('dashboard-cache-assets');
                if (sizeEl) {
                    sizeEl.textContent = '0 B';
                }
                if (assetsEl) {
                    assetsEl.textContent = '0 B';
                }
                window.alert(data.message || 'Кеш очищен.');
            } else {
                window.alert((data && data.message) ? data.message : 'Не удалось очистить кеш.');
            }
        })
        .catch(function () {
            window.alert('Ошибка соединения.');
        });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', sync);
    } else {
        sync();
    }
})();
</script>
