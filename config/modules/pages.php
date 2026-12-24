<?php
// --- config/modules/pages.php (Список страниц) ---
if (!defined('APP_ROOT') || empty($_SESSION['admin_auth'])) {
    die('Доступ запрещен');
}

// Определяем режим
$action = $_GET['action'] ?? 'list';

// Если это редактирование или создание — переключаемся на pages_edit.php
if ($action === 'create' || ($action === 'edit' && !empty($_GET['id']))) {
    include __DIR__ . '/pages/edit.php';
    exit;
}

// Пагинация
$allowedPerPage = [10, 25, 50, 100, 200];

if (!empty($_GET['per_page']) && in_array((int)$_GET['per_page'], $allowedPerPage)) {
    $perPage = (int)$_GET['per_page'];
    $_SESSION['pages_per_page'] = $perPage;
} elseif (!empty($_SESSION['pages_per_page']) && in_array((int)$_SESSION['pages_per_page'], $allowedPerPage)) {
    $perPage = (int)$_SESSION['pages_per_page'];
} else {
    $perPage = 25;
}

$currentPage = max(1, intval($_GET['page'] ?? 1));

// Фильтр по статусу и поиск по названию
$allowedStatuses = ['draft', 'scheduled', 'published', 'archived'];
$statusFilter = '';
if (isset($_GET['status']) && is_string($_GET['status']) && in_array($_GET['status'], $allowedStatuses, true)) {
    $statusFilter = $_GET['status'];
}

$searchQuery = (isset($_GET['q']) && is_string($_GET['q'])) ? trim($_GET['q']) : '';
if (mb_strlen($searchQuery) > 100) {
    $searchQuery = mb_substr($searchQuery, 0, 100);
}

// Сортировка: параметр в адресе важнее сохранённого выбора.
// Копия выбора в cookie нужна, чтобы PHP отрисовал список сразу в нужном порядке.
$allowedSorts = ['date', 'title', 'status'];
$explicitSort = (isset($_GET['sort']) && is_string($_GET['sort']) && in_array($_GET['sort'], $allowedSorts, true))
    ? $_GET['sort']
    : '';
$cookieSort = (isset($_COOKIE['alpin_pages_sort']) && is_string($_COOKIE['alpin_pages_sort']) && in_array($_COOKIE['alpin_pages_sort'], $allowedSorts, true))
    ? $_COOKIE['alpin_pages_sort']
    : '';
$sort = $explicitSort !== '' ? $explicitSort : ($cookieSort !== '' ? $cookieSort : 'date');

$allowedSortOrders = ['asc', 'desc'];
$explicitOrder = (isset($_GET['dir']) && is_string($_GET['dir']) && in_array($_GET['dir'], $allowedSortOrders, true))
    ? $_GET['dir']
    : '';
$cookieOrder = (isset($_COOKIE['alpin_pages_sort_dir']) && is_string($_COOKIE['alpin_pages_sort_dir']) && in_array($_COOKIE['alpin_pages_sort_dir'], $allowedSortOrders, true))
    ? $_COOKIE['alpin_pages_sort_dir']
    : '';
$defaultSortOrder = ($sort === 'date') ? 'desc' : 'asc';
$sortOrder = $defaultSortOrder;
if ($explicitOrder !== '') {
    $sortOrder = $explicitOrder;
} elseif ($cookieOrder !== '' && ($explicitSort === '' || $explicitSort === $cookieSort)) {
    $sortOrder = $cookieOrder;
}
$sortIsCustom = ($sort !== 'date' || $sortOrder !== 'desc');
$orderIsCustom = ($sortOrder !== $defaultSortOrder);

$paginated = getPagesListPaginated($currentPage, $perPage, $statusFilter, $searchQuery, $sort, $sortOrder);
$pagesList = $paginated['pages'];
$totalPages = $paginated['totalPages'];
$totalPagesCount = $paginated['total'];
$currentPage = $paginated['page'];
$statusCounts = $paginated['statusCounts'];
$trashEnabled = isTrashEnabled();

// Ссылка на список с сохранением фильтров
$listUrl = function (array $overrides = []) use ($statusFilter, $searchQuery, $perPage, $sort, $sortOrder, $defaultSortOrder): string {
    $params = array_merge([
        'tab'      => 'pages',
        'status'   => $statusFilter,
        'q'        => $searchQuery,
        'per_page' => $perPage,
        'sort'     => ($sort === 'date' && $sortOrder === 'desc') ? '' : $sort,
        'dir'      => ($sortOrder === $defaultSortOrder) ? '' : $sortOrder,
    ], $overrides);

    $params = array_filter($params, function ($value) {
        return $value !== '' && $value !== null;
    });

    return 'index.php?' . http_build_query($params);
};

$isFiltered = ($statusFilter !== '' || $searchQuery !== '');
?>

<div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4 mb-6">
    <div>
        <h1 class="text-3xl font-bold text-slate-800 mb-2">Страницы сайта</h1>
        <p class="text-slate-500 text-sm">Создание, редактирование и управление страницами сайта.</p>
    </div>

    <div class="flex flex-row gap-2 w-full lg:w-auto">
        <button type="button" data-page-import-open
                class="w-11 h-11 lg:w-auto lg:h-auto px-0 lg:px-4 py-3 bg-white border border-slate-200 text-slate-700 font-bold rounded-xl hover:bg-slate-50 transition-all flex items-center justify-center gap-2 text-sm whitespace-nowrap cursor-pointer shrink-0"
                title="Импортировать страницу из JSON" aria-label="Импортировать страницу из JSON">
            <span class="icon-upload text-base"></span>
            <span class="hidden lg:inline">Импорт</span>
        </button>

        <?php if ($trashEnabled): ?>
            <?php do_action('trash_button', 'page', '?tab=pages'); ?>
        <?php endif; ?>

        <a href="?tab=pages&amp;action=create"
           id="js-pages-create-top"
           class="flex-1 lg:flex-initial lg:w-[140px] px-4 py-3 bg-[var(--primary-color)] text-white font-bold rounded-xl hover:bg-[var(--primary-dark)] transition-all shadow-lg shadow-[var(--primary-color)]/20 flex items-center justify-center gap-2 text-sm whitespace-nowrap">
            <span class="icon-plus text-base"></span>
            <span>Создать</span>
        </a>
    </div>
</div>

<a href="?tab=pages&amp;action=create"
   id="js-pages-create-fab"
   class="hidden fixed right-4 md:right-6 z-40 w-14 h-14 rounded-full bg-[var(--primary-color)] text-white shadow-xl shadow-[var(--primary-color)]/30 flex items-center justify-center hover:bg-[var(--primary-dark)] transition-colors focus:outline-none focus-visible:ring-4 focus-visible:ring-[var(--primary-color)]/30"
   style="bottom: calc(1.5rem + env(safe-area-inset-bottom));"
   aria-label="Создать страницу"
   aria-hidden="true"
   tabindex="-1"
   title="Создать страницу">
    <span class="icon-plus text-2xl"></span>
</a>

<?php echo renderFlash(); ?>

<!-- ФИЛЬТРЫ, ПОИСК И МАССОВЫЕ ДЕЙСТВИЯ -->
<div id="js-pages-filter-bar" class="lg:sticky lg:top-20 lg:z-30 lg:bg-white/95 lg:backdrop-blur-sm py-3 mb-2 space-y-3 border-b border-slate-100">
    <form method="GET" action="index.php" class="flex flex-col sm:flex-row gap-2">
        <input type="hidden" name="tab" value="pages">
        <?php if ($statusFilter !== ''): ?>
            <input type="hidden" name="status" value="<?php echo e($statusFilter); ?>">
        <?php endif; ?>
        <?php if ($sortIsCustom): ?>
            <input type="hidden" name="sort" value="<?php echo e($sort); ?>">
        <?php endif; ?>
        <?php if ($orderIsCustom): ?>
            <input type="hidden" name="dir" value="<?php echo e($sortOrder); ?>">
        <?php endif; ?>
        <input type="hidden" name="per_page" value="<?php echo (int)$perPage; ?>">

        <div class="relative flex-1">
            <span class="icon-search absolute left-3 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></span>
            <input type="search" name="q" value="<?php echo e($searchQuery); ?>"
                   placeholder="Поиск по заголовку, slug или ID"
                   class="w-full pl-9 pr-3 py-2.5 bg-white border border-slate-200 rounded-xl text-sm text-slate-800 focus:outline-none focus:border-[var(--primary-color)]">
        </div>

        <button type="submit"
                class="px-5 py-2.5 bg-slate-800 text-white text-sm font-bold rounded-xl hover:bg-slate-700 transition-all cursor-pointer flex items-center justify-center gap-2">
            <span class="icon-search text-sm"></span> Найти
        </button>

        <?php if ($isFiltered): ?>
            <a href="<?php echo e($listUrl(['status' => '', 'q' => '', 'page' => 1])); ?>"
               class="px-4 py-2.5 bg-white border border-slate-200 text-slate-600 text-sm font-bold rounded-xl hover:bg-slate-50 transition-all flex items-center justify-center gap-2">
                <span class="icon-x text-sm"></span> Сбросить
            </a>
        <?php endif; ?>
    </form>

    <?php
    $statusChips = [
        ''          => ['label' => 'Все',            'count' => $statusCounts['all']],
        'published' => ['label' => 'Опубликованы',   'count' => $statusCounts['published']],
        'draft'     => ['label' => 'Черновики',      'count' => $statusCounts['draft']],
        'scheduled' => ['label' => 'Запланированы',  'count' => $statusCounts['scheduled']],
        'archived'  => ['label' => 'Сняты',          'count' => $statusCounts['archived']],
    ];
    ?>
    <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-1.5">
            <?php foreach ($statusChips as $chipStatus => $chip): ?>
                <?php $isActiveChip = ($statusFilter === $chipStatus); ?>
                <a href="<?php echo e($listUrl(['status' => $chipStatus, 'page' => 1])); ?>"
                   class="px-3 py-1.5 rounded-lg border text-xs font-bold transition-all flex items-center gap-1.5 <?php echo $isActiveChip
                       ? 'bg-[var(--primary-color)] text-white border-[var(--primary-color)]'
                       : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'; ?>">
                    <?php echo e($chip['label']); ?>
                    <span class="text-[10px] px-1.5 py-0.5 rounded-full <?php echo $isActiveChip ? 'bg-white/20' : 'bg-slate-100 text-slate-500'; ?>">
                        <?php echo (int)$chip['count']; ?>
                    </span>
                </a>
            <?php endforeach; ?>
        </div>

        <form method="GET" action="index.php" id="js-pages-sort-form" class="flex items-center gap-2">
            <input type="hidden" name="tab" value="pages">
            <?php if ($statusFilter !== ''): ?>
                <input type="hidden" name="status" value="<?php echo e($statusFilter); ?>">
            <?php endif; ?>
            <?php if ($searchQuery !== ''): ?>
                <input type="hidden" name="q" value="<?php echo e($searchQuery); ?>">
            <?php endif; ?>
            <input type="hidden" name="per_page" value="<?php echo (int)$perPage; ?>">
            <input type="hidden" name="dir" id="js-pages-sort-dir-value" value="<?php echo e($sortOrder); ?>">

            <span id="js-pages-sort-dir" role="button" tabindex="0"
                  class="<?php echo $sortOrder === 'asc' ? 'icon-arrow-up' : 'icon-arrow-down'; ?> text-sm text-slate-500 hover:text-slate-800 cursor-pointer transition-all"
                  title="Направление сортировки: <?php echo $sortOrder === 'asc' ? 'по возрастанию' : 'по убыванию'; ?>. Нажмите, чтобы изменить"
                  aria-label="Изменить направление сортировки"></span>

            <label class="flex items-center gap-2 text-xs text-slate-500 cursor-pointer">
                <span class="sr-only sm:not-sr-only">Сортировка:</span>
                <select name="sort" id="js-pages-sort" aria-label="Сортировка страниц"
                        class="px-2 py-1.5 bg-white border border-slate-200 rounded-lg text-xs text-slate-700 focus:outline-none focus:border-[var(--primary-color)] cursor-pointer">
                    <option value="date"<?php echo $sort === 'date' ? ' selected' : ''; ?>>По дате изменения</option>
                    <option value="title"<?php echo $sort === 'title' ? ' selected' : ''; ?>>По заголовку</option>
                    <option value="status"<?php echo $sort === 'status' ? ' selected' : ''; ?>>По статусу</option>
                </select>
            </label>
        </form>
    </div>
</div>

<!-- Форма массовых действий: чекбоксы в таблице связаны через form="bulk-pages-form" -->
<form id="bulk-pages-form" method="POST" action="index.php?tab=pages">
    <input type="hidden" name="csrf_token" value="<?php echo e($token); ?>">
    <input type="hidden" name="bulk_pages_action" value="1">
    <input type="hidden" name="bulk_action" id="bulk-pages-action" value="">
    <input type="hidden" name="redirect_status" value="<?php echo e($statusFilter); ?>">
    <input type="hidden" name="redirect_q" value="<?php echo e($searchQuery); ?>">
    <input type="hidden" name="redirect_sort" value="<?php echo e($sort); ?>">
    <input type="hidden" name="redirect_dir" value="<?php echo e($sortOrder); ?>">

    <div id="bulk-pages-bar" class="hidden mb-4 flex flex-wrap items-center justify-between gap-3 p-3 bg-slate-800 text-white rounded-2xl shadow-lg">
        <div class="text-sm">
            Выбрано страниц: <strong id="bulk-pages-count">0</strong>
            <span class="text-slate-400">(максимум 200 за раз)</span>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" onclick="window.bulkPagesSubmit('publish', false)"
                    class="px-3 py-2 bg-emerald-500 text-white text-xs font-bold rounded-lg hover:bg-emerald-600 transition-all cursor-pointer flex items-center gap-1.5">
                <span class="icon-circle-check text-sm"></span> Опубликовать
            </button>
            <button type="button" onclick="window.bulkPagesSubmit('unpublish', false)"
                    class="px-3 py-2 bg-amber-500 text-white text-xs font-bold rounded-lg hover:bg-amber-600 transition-all cursor-pointer flex items-center gap-1.5">
                <span class="icon-archive text-sm"></span> Снять с публикации
            </button>
            <button type="button" onclick="window.bulkPagesSubmit('trash', true)"
                    class="px-3 py-2 bg-rose-500 text-white text-xs font-bold rounded-lg hover:bg-rose-600 transition-all cursor-pointer flex items-center gap-1.5">
                <span class="icon-trash-2 text-sm"></span> <?php echo $trashEnabled ? 'В корзину' : 'Удалить'; ?>
            </button>
            <button type="button" onclick="window.bulkPagesClear()"
                    class="px-3 py-2 bg-white/10 text-white text-xs font-bold rounded-lg hover:bg-white/20 transition-all cursor-pointer">
                Снять выбор
            </button>
        </div>
    </div>
</form>

<!-- ДЕСКТОПНАЯ ВЕРСИЯ: Таблица -->
<div class="w-full desktop-only">
    <?php if (empty($pagesList)): ?>
        <div class="bg-white rounded-2xl border border-slate-100 p-12 text-center text-slate-400 shadow-sm">
            <span class="icon-file-text text-4xl block mb-4 text-slate-300"></span>
            <?php if ($isFiltered): ?>
                <p class="text-lg font-semibold text-slate-600">Ничего не найдено</p>
                <p class="text-sm mt-2">Измените запрос или <a href="<?php echo e($listUrl(['status' => '', 'q' => '', 'page' => 1])); ?>" class="text-[var(--primary-color)] font-semibold hover:underline">сбросьте фильтры</a>.</p>
            <?php else: ?>
                <p class="text-lg font-semibold text-slate-600">Страницы отсутствуют</p>
                <p class="text-sm mt-2">Создайте первую страницу, нажав кнопку выше.</p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="bg-white rounded-2xl border border-slate-100 shadow-sm overflow-clip">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-100 text-[10px] font-bold text-slate-400 uppercase tracking-wider bg-slate-50">
                        <th class="js-pages-sticky-th sticky top-20 z-20 bg-slate-50 py-4 px-4 w-10">
                            <input type="checkbox" id="js-pages-select-all"
                                   class="w-4 h-4 rounded border-slate-300 text-[var(--primary-color)] focus:ring-[var(--primary-color)] cursor-pointer"
                                   title="Выбрать все страницы на странице">
                        </th>
                        <th class="js-pages-sticky-th sticky top-20 z-20 bg-slate-50 py-4 px-4">ID</th>
                        <th class="js-pages-sticky-th sticky top-20 z-20 bg-slate-50 py-4">Заголовок</th>
                        <th class="js-pages-sticky-th sticky top-20 z-20 bg-slate-50 py-4">ЧПУ (Slug)</th>
                        <th class="js-pages-sticky-th sticky top-20 z-20 bg-slate-50 py-4">Шаблон</th>
                        <th class="js-pages-sticky-th sticky top-20 z-20 bg-slate-50 py-4">Статус</th>
                        <th class="js-pages-sticky-th sticky top-20 z-20 bg-slate-50 py-4">Изменена</th>
                        <th class="js-pages-sticky-th sticky top-20 z-20 bg-slate-50 py-4 text-right pr-4">Действия</th>
                    </tr>
                </thead>
                <tbody class="text-sm text-slate-700">
                    <?php foreach ($pagesList as $page): ?>
                        <?php 
                        $isHome = ($page['slug'] === '');
                        $badge = getPageStatusBadge($page);
                        $frontUrl = absoluteUrl($isHome ? '/' : '/' . $page['slug']);
                        $isFrontVisible = (($page['status'] ?? '') === 'published')
                            && (empty($page['unpublish_at']) || (int)$page['unpublish_at'] > time());
                        ?>
                        <tr class="hover:bg-slate-50 transition-colors group border-b border-slate-100">
                            <td class="py-3 px-4">
                                <input type="checkbox" form="bulk-pages-form" name="ids[]" value="<?php echo e($page['id']); ?>"
                                       class="js-page-check w-4 h-4 rounded border-slate-300 text-[var(--primary-color)] focus:ring-[var(--primary-color)] cursor-pointer">
                            </td>
                            <td class="py-3 px-4 font-mono text-xs text-slate-400"><?php echo e($page['id']); ?></td>
                            <td class="py-3 font-semibold text-slate-800">
                                <?php if ($page['id'] !== getHomePageId()): ?>
                                    <span class="inline-flex items-center gap-1">
                                        <a href="?tab=pages&action=edit&id=<?php echo e($page['id']); ?>" class="hover:text-[var(--primary-color)] hover:underline transition-colors"><?php echo e($page['title']); ?></a>
                                        <button type="submit" form="page-actions-<?php echo e($page['id']); ?>" name="page_set_home" value="1" class="icon-star text-slate-300 text-sm hover:text-amber-500 transition-colors cursor-pointer" title="Сделать главной" onclick="return confirm('Сделать страницу &quot;<?php echo e($page['title']); ?>&quot; главной?')"></button>
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center gap-1">
                                        <a href="?tab=pages&action=edit&id=<?php echo e($page['id']); ?>" class="hover:text-[var(--primary-color)] hover:underline transition-colors"><?php echo e($page['title']); ?></a>
                                        <button type="submit" form="page-actions-<?php echo e($page['id']); ?>" name="page_unset_home" value="1" class="icon-star text-amber-500 text-sm hover:text-rose-500 transition-colors cursor-pointer" title="Снять с главной" onclick="return confirm('Снять страницу &quot;<?php echo e($page['title']); ?>&quot; с главной? Адрес / покажет заглушку')"></button>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="py-3 font-mono text-xs text-slate-500">
                                <?php echo $isHome ? '/' : '/' . e($page['slug']); ?>
                            </td>
                            <td class="py-3 text-slate-600"><?php echo e($page['template'] ?? 'full-width'); ?></td>
                            <td class="py-3">
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold <?php echo $badge['class']; ?>">
                                    <span class="<?php echo e($badge['icon']); ?> text-[10px]"></span>
                                    <?php echo e($badge['label']); ?>
                                </span>
                            </td>
                            <td class="py-3 text-xs text-slate-500 whitespace-nowrap">
                                <?php echo e(date('d.m.Y H:i', (int)$page['mtime'])); ?>
                            </td>
                            <td class="py-3 text-right px-3">
                                <div class="flex items-center justify-end gap-1">
                                    <a href="?tab=pages&action=edit&id=<?php echo e($page['id']); ?>" class="w-7 h-7 rounded-lg flex items-center justify-center border border-slate-200 text-slate-500 hover:text-slate-800 bg-white hover:bg-slate-50 transition-all" title="Редактировать">
                                        <span class="icon-edit text-sm"></span>
                                    </a>

                                    <?php if ($isFrontVisible): ?>
                                        <a href="<?php echo e($frontUrl); ?>" target="_blank" rel="noopener" class="w-7 h-7 rounded-lg flex items-center justify-center border border-slate-200 text-slate-500 hover:text-slate-800 bg-white hover:bg-slate-50 transition-all" title="Открыть на сайте">
                                            <span class="icon-eye text-sm"></span>
                                        </a>
                                    <?php else: ?>
                                        <span class="w-7 h-7 rounded-lg flex items-center justify-center border border-slate-100 text-slate-300 bg-slate-50 cursor-not-allowed" title="Не опубликована — на сайте недоступна" aria-label="Не опубликована — на сайте недоступна">
                                            <span class="icon-eye-off text-sm"></span>
                                        </span>
                                    <?php endif; ?>

                                    <button type="button" class="js-copy-page-url w-7 h-7 rounded-lg flex items-center justify-center border border-slate-200 text-slate-500 hover:text-slate-800 bg-white hover:bg-slate-50 transition-all cursor-pointer" data-url="<?php echo e($frontUrl); ?>" title="Скопировать ссылку">
                                        <span class="icon-link text-sm"></span>
                                    </button>

                                    <form id="page-actions-<?php echo e($page['id']); ?>" method="POST" action="index.php?tab=pages" class="flex items-center gap-1">
                                        <input type="hidden" name="csrf_token" value="<?php echo e($token); ?>">
                                        <input type="hidden" name="id" value="<?php echo e($page['id']); ?>">

                                        <button type="submit" name="export_page" value="1" class="w-7 h-7 rounded-lg flex items-center justify-center border border-slate-200 text-slate-500 hover:text-slate-800 bg-white hover:bg-slate-50 transition-all cursor-pointer" title="Экспортировать в JSON" aria-label="Экспортировать страницу в JSON">
                                            <span class="icon-download text-sm"></span>
                                        </button>

                                        <button type="submit" name="page_clone" value="1" class="w-7 h-7 rounded-lg flex items-center justify-center border border-slate-200 text-slate-500 hover:text-slate-800 bg-white hover:bg-slate-50 transition-all cursor-pointer" title="Клонировать" onclick="return confirm('Клонировать страницу &quot;<?php echo e($page['title']); ?>&quot;?')">
                                            <span class="icon-copy text-sm"></span>
                                        </button>

                                        <?php if (!$isHome): ?>
                                            <button type="submit" name="page_delete" value="1" class="w-7 h-7 rounded-lg flex items-center justify-center border border-rose-100 text-rose-500 hover:text-rose-800 bg-white hover:bg-rose-50 transition-all cursor-pointer" title="Удалить" onclick="<?php echo e(confirmOnclick(getDeleteConfirmMessage('page', $page['title']))); ?>">
                                                <span class="icon-trash-2 text-sm"></span>
                                            </button>
                                        <?php else: ?>
                                            <button type="button" class="w-7 h-7 rounded-lg flex items-center justify-center border border-slate-200 text-slate-400 bg-slate-50 cursor-not-allowed opacity-40" title="Главную страницу нельзя удалить" disabled>
                                                <span class="icon-trash-2 text-sm"></span>
                                            </button>
                                        <?php endif; ?>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- МОБИЛЬНАЯ ВЕРСИЯ: Карточки -->
<div class="mobile-only space-y-4">
    <?php if (empty($pagesList)): ?>
        <div class="bg-white rounded-2xl border border-slate-100 p-8 text-center text-slate-400 shadow-sm">
            <span class="icon-file-text text-3xl block mb-3 text-slate-300"></span>
            <?php if ($isFiltered): ?>
                <p class="text-sm font-semibold text-slate-600">Ничего не найдено</p>
                <p class="text-xs mt-1">Измените запрос или <a href="<?php echo e($listUrl(['status' => '', 'q' => '', 'page' => 1])); ?>" class="text-[var(--primary-color)] font-semibold hover:underline">сбросьте фильтры</a>.</p>
            <?php else: ?>
                <p class="text-sm font-semibold text-slate-600">Страницы отсутствуют</p>
                <p class="text-xs mt-1">Создайте первую страницу.</p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <?php foreach ($pagesList as $page): ?>
            <?php 
            $isHome = ($page['slug'] === '');
            $badge = getPageStatusBadge($page);
            $frontUrl = absoluteUrl($isHome ? '/' : '/' . $page['slug']);
            $isFrontVisible = (($page['status'] ?? '') === 'published')
                && (empty($page['unpublish_at']) || (int)$page['unpublish_at'] > time());
            ?>
            <div class="bg-white p-4 rounded-2xl border border-slate-100 shadow-sm">
                <div class="flex items-start justify-between border-b border-slate-100 pb-3 mb-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <input type="checkbox" form="bulk-pages-form" name="ids[]" value="<?php echo e($page['id']); ?>"
                                   class="js-page-check w-4 h-4 rounded border-slate-300 text-[var(--primary-color)] focus:ring-[var(--primary-color)] cursor-pointer">
                            <?php if ($page['id'] !== getHomePageId()): ?>
                                <span class="inline-flex items-center gap-1">
                                    <a href="?tab=pages&action=edit&id=<?php echo e($page['id']); ?>" class="text-base font-bold text-slate-800 hover:text-[var(--primary-color)] hover:underline transition-colors"><?php echo e($page['title']); ?></a>
                                    <button type="submit" form="page-actions-mobile-<?php echo e($page['id']); ?>" name="page_set_home" value="1" class="icon-star text-slate-300 text-sm hover:text-amber-500 transition-colors cursor-pointer" title="Сделать главной" onclick="return confirm('Сделать страницу &quot;<?php echo e($page['title']); ?>&quot; главной?')"></button>
                                </span>
                            <?php else: ?>
                                <span class="inline-flex items-center gap-1">
                                    <a href="?tab=pages&action=edit&id=<?php echo e($page['id']); ?>" class="text-base font-bold text-slate-800 hover:text-[var(--primary-color)] hover:underline transition-colors"><?php echo e($page['title']); ?></a>
                                    <button type="submit" form="page-actions-mobile-<?php echo e($page['id']); ?>" name="page_unset_home" value="1" class="icon-star text-amber-500 text-sm hover:text-rose-500 transition-colors cursor-pointer" title="Снять с главной" onclick="return confirm('Снять страницу &quot;<?php echo e($page['title']); ?>&quot; с главной? Адрес / покажет заглушку')"></button>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-bold <?php echo $badge['class']; ?>">
                        <span class="<?php echo e($badge['icon']); ?> text-[10px]"></span>
                        <?php echo e($badge['label']); ?>
                    </span>
                </div>
                
                <div class="grid grid-cols-2 gap-2 text-xs text-slate-500 mb-3">
                    <div>
                        <span class="block text-[9px] uppercase tracking-wider text-slate-400 font-semibold mb-0.5">ЧПУ</span>
                        <span class="font-mono font-medium text-slate-700"><?php echo $isHome ? '/' : '/' . e($page['slug']); ?></span>
                    </div>
                    <div>
                        <span class="block text-[9px] uppercase tracking-wider text-slate-400 font-semibold mb-0.5">Шаблон</span>
                        <span class="font-medium text-slate-700"><?php echo e($page['template'] ?? 'full-width'); ?></span>
                    </div>
                    <div class="col-span-2">
                        <span class="block text-[9px] uppercase tracking-wider text-slate-400 font-semibold mb-0.5">Изменена</span>
                        <span class="font-medium text-slate-700"><?php echo e(date('d.m.Y H:i', (int)$page['mtime'])); ?></span>
                    </div>
                </div>

                <div class="flex flex-col gap-2 pt-2 border-t border-slate-100">
                    <div class="flex items-center gap-2">
                        <?php if ($isFrontVisible): ?>
                            <a href="<?php echo e($frontUrl); ?>" target="_blank" rel="noopener" class="flex-1 h-10 bg-white border border-slate-200 text-slate-600 rounded-lg text-xs font-bold flex items-center justify-center gap-1 transition-all cursor-pointer hover:bg-slate-50" title="Открыть на сайте">
                                <span class="icon-eye text-xs"></span> Открыть на сайте
                            </a>
                        <?php else: ?>
                            <span class="flex-1 h-10 bg-slate-50 border border-slate-100 text-slate-300 rounded-lg text-xs font-bold flex items-center justify-center gap-1 cursor-not-allowed" title="Не опубликована — на сайте недоступна">
                                <span class="icon-eye-off text-xs"></span> Не опубликована
                            </span>
                        <?php endif; ?>
                        <button type="button" class="js-copy-page-url flex-1 h-10 bg-white border border-slate-200 text-slate-600 rounded-lg text-xs font-bold flex items-center justify-center gap-1 transition-all cursor-pointer hover:bg-slate-50" data-url="<?php echo e($frontUrl); ?>" title="Скопировать ссылку">
                            <span class="icon-link text-xs"></span> Копировать ссылку
                        </button>
                    </div>

                    <div class="flex items-center gap-2">
                        <a href="?tab=pages&action=edit&id=<?php echo e($page['id']); ?>" class="flex-1 h-10 bg-white border border-slate-200 text-slate-600 rounded-lg text-xs font-bold flex items-center justify-center gap-1 transition-all cursor-pointer hover:bg-slate-50">
                            <span class="icon-edit text-xs"></span> Редактировать
                        </a>

                        <button type="submit" form="page-actions-mobile-<?php echo e($page['id']); ?>" name="page_clone" value="1" class="flex-1 h-10 bg-white border border-slate-200 text-slate-600 rounded-lg text-xs font-bold flex items-center justify-center gap-1 transition-all cursor-pointer hover:bg-slate-50" onclick="return confirm('Клонировать страницу &quot;<?php echo e($page['title']); ?>&quot;?')">
                            <span class="icon-copy text-xs"></span> Клонировать
                        </button>
                    </div>

                    <form id="page-actions-mobile-<?php echo e($page['id']); ?>" method="POST" action="index.php?tab=pages" class="flex items-center gap-2">
                        <input type="hidden" name="csrf_token" value="<?php echo e($token); ?>">
                        <input type="hidden" name="id" value="<?php echo e($page['id']); ?>">

                        <button type="submit" name="export_page" value="1" class="flex-1 h-10 bg-white border border-slate-200 text-slate-600 rounded-lg text-xs font-bold flex items-center justify-center gap-1 transition-all cursor-pointer hover:bg-slate-50" title="Экспортировать в JSON">
                            <span class="icon-download text-xs"></span> Экспорт
                        </button>

                        <?php if (!$isHome): ?>
                            <button type="submit" name="page_delete" value="1" class="flex-1 h-10 bg-white border border-rose-100 text-rose-500 rounded-lg text-xs font-bold flex items-center justify-center gap-1 transition-all cursor-pointer hover:bg-rose-50" onclick="<?php echo e(confirmOnclick(getDeleteConfirmMessage('page', $page['title']))); ?>">
                                <span class="icon-trash-2 text-xs"></span> Удалить
                            </button>
                        <?php else: ?>
                            <button type="button" class="flex-1 h-10 bg-slate-50 border border-slate-100 text-slate-300 rounded-lg text-xs font-bold flex items-center justify-center gap-1 cursor-not-allowed opacity-60" disabled title="Главную страницу нельзя удалить">
                                <span class="icon-trash-2 text-xs"></span> Удалить
                            </button>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- ПАГИНАЦИЯ -->
<?php if (!empty($pagesList)): ?>
    <div class="mt-6 pt-6 border-t border-slate-100 flex flex-col sm:flex-row items-center justify-between gap-4">
        
        <!-- Левая часть: инфа + селект -->
        <div class="flex flex-wrap items-center gap-3 text-xs text-slate-500">
            <span>
                Показано <strong class="text-slate-700"><?php echo count($pagesList); ?></strong>
                из <strong class="text-slate-700"><?php echo $totalPagesCount; ?></strong>
                <?php if ($isFiltered): ?>
                    <span class="text-slate-400">(всего <?php echo (int)$statusCounts['all']; ?>)</span>
                <?php endif; ?>
            </span>

            <span class="text-slate-300">|</span>

            <form method="GET" action="index.php" class="flex items-center gap-2">
                <input type="hidden" name="tab" value="pages">
                <?php if ($statusFilter !== ''): ?>
                    <input type="hidden" name="status" value="<?php echo e($statusFilter); ?>">
                <?php endif; ?>
                <?php if ($searchQuery !== ''): ?>
                    <input type="hidden" name="q" value="<?php echo e($searchQuery); ?>">
                <?php endif; ?>
                <?php if ($sortIsCustom): ?>
                    <input type="hidden" name="sort" value="<?php echo e($sort); ?>">
                <?php endif; ?>
                <?php if ($orderIsCustom): ?>
                    <input type="hidden" name="dir" value="<?php echo e($sortOrder); ?>">
                <?php endif; ?>

                <label class="flex items-center gap-2 cursor-pointer">
                    <span>Показывать:</span>
                    <select name="per_page" onchange="this.form.submit()"
                            class="px-2 py-1 bg-white border border-slate-200 rounded-lg text-xs text-slate-700 focus:outline-none focus:border-[var(--primary-color)] cursor-pointer">
                        <?php foreach ([10, 25, 50, 100, 200] as $opt): ?>
                            <option value="<?php echo $opt; ?>" <?php echo $perPage === $opt ? 'selected' : ''; ?>>
                                <?php echo $opt; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </form>
        </div>
        
        <!-- Правая часть: навигация -->
        <?php if ($totalPages > 1): ?>
            <div class="flex items-center gap-1">
                <?php if ($currentPage > 1): ?>
                    <a href="<?php echo e($listUrl(['page' => $currentPage - 1])); ?>" class="w-8 h-8 rounded-lg flex items-center justify-center border border-slate-200 text-slate-500 hover:bg-slate-50 transition-all">
                        <span class="icon-chevron-left text-sm"></span>
                    </a>
                <?php endif; ?>

                <?php
                $start = max(1, $currentPage - 2);
                $end = min($totalPages, $currentPage + 2);

                if ($start > 1): ?>
                    <a href="<?php echo e($listUrl(['page' => 1])); ?>" class="w-8 h-8 rounded-lg flex items-center justify-center border border-slate-200 text-slate-500 hover:bg-slate-50 transition-all text-xs font-bold">1</a>
                    <?php if ($start > 2): ?>
                        <span class="text-slate-300 text-xs px-1">…</span>
                    <?php endif; ?>
                <?php endif; ?>

                <?php for ($i = $start; $i <= $end; $i++): ?>
                    <a href="<?php echo e($listUrl(['page' => $i])); ?>" class="w-8 h-8 rounded-lg flex items-center justify-center border <?php echo $i === $currentPage ? 'bg-[var(--primary-color)] text-white border-[var(--primary-color)]' : 'border-slate-200 text-slate-500 hover:bg-slate-50'; ?> transition-all text-xs font-bold">
                        <?php echo $i; ?>
                    </a>
                <?php endfor; ?>

                <?php if ($end < $totalPages): ?>
                    <?php if ($end < $totalPages - 1): ?>
                        <span class="text-slate-300 text-xs px-1">…</span>
                    <?php endif; ?>
                    <a href="<?php echo e($listUrl(['page' => $totalPages])); ?>" class="w-8 h-8 rounded-lg flex items-center justify-center border border-slate-200 text-slate-500 hover:bg-slate-50 transition-all text-xs font-bold"><?php echo $totalPages; ?></a>
                <?php endif; ?>

                <?php if ($currentPage < $totalPages): ?>
                    <a href="<?php echo e($listUrl(['page' => $currentPage + 1])); ?>" class="w-8 h-8 rounded-lg flex items-center justify-center border border-slate-200 text-slate-500 hover:bg-slate-50 transition-all">
                        <span class="icon-chevron-right text-sm"></span>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
        
    </div>
<?php endif; ?>

<!-- Модалка импорта страницы -->
<div id="page-import-modal" class="modal-backdrop-fixed" role="dialog" aria-modal="true" aria-labelledby="page-import-title">
    <div class="modal-content-card flex flex-col" style="max-width: 560px; max-height: 90vh;">
        <div class="p-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/50 flex-shrink-0">
            <div>
                <h3 id="page-import-title" class="text-base font-bold text-slate-800">Импорт страницы</h3>
                <p class="text-xs text-slate-400 mt-0.5">Файл JSON, экспортированный из AlPin CMS</p>
            </div>
            <button type="button" data-page-import-close class="w-10 h-10 flex items-center justify-center bg-white border border-slate-200 text-slate-400 rounded-lg hover:text-slate-600 transition-all cursor-pointer" aria-label="Закрыть">
                <span class="icon-x text-xl"></span>
            </button>
        </div>

        <form id="page-import-form" method="POST" action="index.php?tab=pages" enctype="multipart/form-data" class="flex flex-col flex-1 min-h-0">
            <input type="hidden" name="csrf_token" value="<?php echo e($token); ?>">
            <input type="hidden" name="import_page" value="1">

            <div class="p-4 overflow-y-auto flex-1 min-h-0 space-y-4">
                <label id="page-import-drop" class="block border-2 border-dashed border-slate-300 rounded-xl p-6 text-center cursor-pointer hover:border-[var(--primary-color)] transition-all">
                    <input type="file" name="page_file" id="page-import-file" accept=".json,application/json" class="sr-only">

                    <span id="page-import-drop-empty" class="block">
                        <span class="icon-upload-cloud text-3xl text-slate-300 block mb-2"></span>
                        <span class="block text-sm font-medium text-slate-600">Выберите JSON-файл страницы</span>
                        <span class="block text-xs text-slate-400 mt-1">или перетащите его сюда — до 2 МБ</span>
                    </span>

                    <span id="page-import-file-info" class="hidden">
                        <span class="icon-file-text text-2xl text-emerald-500 block mb-1"></span>
                        <span id="page-import-file-name" class="block text-sm font-semibold text-slate-700 break-all"></span>
                        <span id="page-import-file-size" class="block text-xs text-slate-400 mt-0.5"></span>
                    </span>
                </label>

                <div id="page-import-error" class="hidden p-3 text-xs font-semibold text-rose-800 bg-rose-50 border border-rose-200 rounded-xl" role="alert"></div>

                <div class="p-3 bg-slate-50 border border-slate-100 rounded-xl text-xs text-slate-500 leading-relaxed">
                    <p><strong class="text-slate-700">Страница будет создана как черновик</strong> с новым ЧПУ — существующие страницы не изменятся.</p>
                    <p class="mt-1">Все используемые модули должны быть установлены. История изменений и ссылки предпросмотра не переносятся.</p>
                </div>
            </div>

            <div class="p-4 border-t border-slate-100 flex justify-end gap-2 flex-shrink-0">
                <button type="button" data-page-import-close class="px-4 py-2 border border-slate-200 text-slate-600 rounded-xl hover:bg-slate-50 transition cursor-pointer">Отмена</button>
                <button type="submit" id="page-import-submit" class="px-4 py-2 bg-[var(--primary-color)] text-white font-bold rounded-xl hover:bg-[var(--primary-dark)] transition shadow-lg shadow-[var(--primary-color)]/20 cursor-pointer">
                    <span class="icon-upload-cloud mr-2"></span> Импортировать
                </button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    'use strict';

    function pageChecks() {
        return Array.prototype.slice.call(document.querySelectorAll('.js-page-check'));
    }

    function updateBulkBar() {
        var checks = pageChecks();
        var selected = checks.filter(function (checkbox) { return checkbox.checked; });
        var bar = document.getElementById('bulk-pages-bar');
        var count = document.getElementById('bulk-pages-count');
        var master = document.getElementById('js-pages-select-all');

        if (count) {
            count.textContent = String(selected.length);
        }

        if (bar) {
            bar.classList.toggle('hidden', selected.length === 0);
        }

        if (master) {
            master.checked = checks.length > 0 && selected.length === checks.length;
            master.indeterminate = selected.length > 0 && selected.length < checks.length;
        }
    }

    document.addEventListener('change', function (event) {
        var target = event.target;
        if (!target) {
            return;
        }

        if (target.id === 'js-pages-select-all') {
            pageChecks().forEach(function (checkbox) {
                checkbox.checked = target.checked;
            });
            updateBulkBar();
            return;
        }

        if (target.classList && target.classList.contains('js-page-check')) {
            updateBulkBar();
        }
    });

    window.bulkPagesSubmit = function (action, askConfirm) {
        var form = document.getElementById('bulk-pages-form');
        var actionField = document.getElementById('bulk-pages-action');
        if (!form || !actionField) {
            return;
        }

        var selected = pageChecks().filter(function (checkbox) { return checkbox.checked; });
        if (selected.length === 0) {
            return;
        }

        var confirmText = <?php echo json_encode(
            $trashEnabled
                ? 'Переместить выбранные страницы в корзину?'
                : 'Корзина отключена. Выбранные страницы будут удалены окончательно. Продолжить?',
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        ); ?>;

        if (action === 'trash' && askConfirm && !window.confirm(confirmText)) {
            return;
        }

        actionField.value = action;
        form.submit();
    };

    window.bulkPagesClear = function () {
        pageChecks().forEach(function (checkbox) {
            checkbox.checked = false;
        });
        updateBulkBar();
    };

    // Копирование фронт-ссылки: делегирование на document, чтобы работало
    // и для десктопной таблицы, и для мобильных карточек.
    function copyPageLinkFallback(text) {
        var area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.position = 'fixed';
        area.style.top = '-1000px';
        area.style.opacity = '0';
        document.body.appendChild(area);
        area.select();
        var ok = false;
        try {
            ok = document.execCommand('copy');
        } catch (e) {
            ok = false;
        }
        area.remove();
        return ok;
    }

    document.addEventListener('click', function (event) {
        var btn = event.target && event.target.closest ? event.target.closest('.js-copy-page-url') : null;
        if (!btn) {
            return;
        }

        var url = btn.getAttribute('data-url') || '';
        if (!url) {
            return;
        }

        function showCopied() {
            var icon = btn.querySelector('.icon-link, .icon-check');
            if (!icon) {
                return;
            }
            icon.classList.remove('icon-link');
            icon.classList.add('icon-check');
            btn.style.color = '#059669';
            if (btn._copyResetTimer) {
                window.clearTimeout(btn._copyResetTimer);
            }
            btn._copyResetTimer = window.setTimeout(function () {
                icon.classList.remove('icon-check');
                icon.classList.add('icon-link');
                btn.style.color = '';
                btn._copyResetTimer = null;
            }, 1500);
        }

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(url).then(showCopied).catch(function () {
                if (copyPageLinkFallback(url)) {
                    showCopied();
                }
            });
        } else if (copyPageLinkFallback(url)) {
            showCopied();
        }
    });

    // Плавающая кнопка «+»: появляется, когда верхняя кнопка «Создать»
    // уехала за пределы экрана, и прячется при возврате наверх.
    var topCreateButton = document.getElementById('js-pages-create-top');
    var createFab = document.getElementById('js-pages-create-fab');

    function setCreateFabVisible(visible) {
        if (!createFab) {
            return;
        }
        createFab.classList.toggle('hidden', !visible);
        createFab.setAttribute('aria-hidden', visible ? 'false' : 'true');
        createFab.tabIndex = visible ? 0 : -1;
    }

    function updateCreateFabFromScroll() {
        if (!topCreateButton) {
            return;
        }
        var rect = topCreateButton.getBoundingClientRect();
        setCreateFabVisible(rect.bottom < 0);
    }

    if (topCreateButton && createFab) {
        if ('IntersectionObserver' in window) {
            var createFabObserver = new IntersectionObserver(function (entries) {
                setCreateFabVisible(!entries[0].isIntersecting);
            }, { threshold: 0 });
            createFabObserver.observe(topCreateButton);
        } else {
            window.addEventListener('scroll', updateCreateFabFromScroll, { passive: true });
            window.addEventListener('resize', updateCreateFabFromScroll);
            updateCreateFabFromScroll();
        }
    }

    // Сортировка списка страниц: выбор и направление хранятся в localStorage
    // и дублируются cookie, чтобы PHP сразу отрисовал список в нужном порядке.
    var PAGES_SORT_STORAGE_KEY = 'alpin_pages_sort';
    var PAGES_SORT_DIR_STORAGE_KEY = 'alpin_pages_sort_dir';
    var PAGES_SORT_COOKIE = 'alpin_pages_sort';
    var PAGES_SORT_DIR_COOKIE = 'alpin_pages_sort_dir';
    var PAGES_ALLOWED_SORTS = ['date', 'title', 'status'];
    var PAGES_ALLOWED_ORDERS = ['asc', 'desc'];
    var pagesSortSelect = document.getElementById('js-pages-sort');
    var pagesSortForm = document.getElementById('js-pages-sort-form');
    var pagesSortDirInput = document.getElementById('js-pages-sort-dir-value');
    var pagesSortDirToggle = document.getElementById('js-pages-sort-dir');

    function isAllowedPagesSort(value) {
        return PAGES_ALLOWED_SORTS.indexOf(value) !== -1;
    }

    function isAllowedPagesSortOrder(value) {
        return PAGES_ALLOWED_ORDERS.indexOf(value) !== -1;
    }

    function defaultPagesSortOrder(sort) {
        return sort === 'date' ? 'desc' : 'asc';
    }

    function readPagesCookie(name) {
        var parts = document.cookie ? document.cookie.split(';') : [];
        for (var i = 0; i < parts.length; i++) {
            var pair = parts[i].trim().split('=');
            if (pair[0] !== name) {
                continue;
            }
            var value = pair.slice(1).join('=');
            try {
                return decodeURIComponent(value);
            } catch (e) {
                return value;
            }
        }
        return '';
    }

    function writePagesCookie(name, value) {
        var path = window.location.pathname.replace(/[^/]*$/, '') || '/';
        var cookie = name + '=' + encodeURIComponent(value)
            + '; path=' + path + '; max-age=31536000; SameSite=Lax';
        if (window.location.protocol === 'https:') {
            cookie += '; Secure';
        }
        document.cookie = cookie;
    }

    function readStoredPagesSort() {
        var sort = '';
        var dir = '';

        try {
            var storedSort = window.localStorage.getItem(PAGES_SORT_STORAGE_KEY);
            var storedDir = window.localStorage.getItem(PAGES_SORT_DIR_STORAGE_KEY);
            if (isAllowedPagesSort(storedSort)) {
                sort = storedSort;
            }
            if (isAllowedPagesSortOrder(storedDir)) {
                dir = storedDir;
            }
        } catch (e) {
            // localStorage может быть недоступен — используем cookie
        }

        if (!sort) {
            var cookieSort = readPagesCookie(PAGES_SORT_COOKIE);
            if (isAllowedPagesSort(cookieSort)) {
                sort = cookieSort;
            }
        }
        if (!dir) {
            var cookieDir = readPagesCookie(PAGES_SORT_DIR_COOKIE);
            if (isAllowedPagesSortOrder(cookieDir)) {
                dir = cookieDir;
            }
        }

        if (!sort) {
            return null;
        }
        if (!dir) {
            dir = defaultPagesSortOrder(sort);
        }
        return { sort: sort, dir: dir };
    }

    function persistPagesSort(sort, dir) {
        if (!isAllowedPagesSort(sort)) {
            return;
        }
        if (!isAllowedPagesSortOrder(dir)) {
            dir = defaultPagesSortOrder(sort);
        }
        try {
            window.localStorage.setItem(PAGES_SORT_STORAGE_KEY, sort);
            window.localStorage.setItem(PAGES_SORT_DIR_STORAGE_KEY, dir);
        } catch (e) {
            // Приватный режим или переполненное хранилище — не мешаем работе
        }
        writePagesCookie(PAGES_SORT_COOKIE, sort);
        writePagesCookie(PAGES_SORT_DIR_COOKIE, dir);
    }

    function updatePagesSortDirUi(dir) {
        var isAsc = dir === 'asc';
        if (pagesSortDirToggle) {
            pagesSortDirToggle.classList.toggle('icon-arrow-up', isAsc);
            pagesSortDirToggle.classList.toggle('icon-arrow-down', !isAsc);
            var tip = 'Направление сортировки: ' + (isAsc ? 'по возрастанию' : 'по убыванию')
                + '. Нажмите, чтобы изменить';
            pagesSortDirToggle.title = tip;
            pagesSortDirToggle.setAttribute('aria-label', tip);
        }
    }

    // Закреплённые фильтры и шапка таблицы: шапка таблицы становится
    // сразу под панелью фильтров, а её отступ зависит от высоты админ-хедера.
    var pagesFilterBar = document.getElementById('js-pages-filter-bar');
    var adminHeader = document.querySelector('header');
    var pagesStickyThs = document.querySelectorAll('.js-pages-sticky-th');

    function updatePagesStickyOffsets() {
        var headerHeight = adminHeader ? adminHeader.offsetHeight : 80;
        var filterHeight = pagesFilterBar ? pagesFilterBar.offsetHeight : 0;

        if (pagesFilterBar) {
            pagesFilterBar.style.top = headerHeight + 'px';
        }
        for (var i = 0; i < pagesStickyThs.length; i++) {
            pagesStickyThs[i].style.top = (headerHeight + filterHeight) + 'px';
        }
    }

    function initPagesStickyOffsets() {
        updatePagesStickyOffsets();
        window.addEventListener('resize', updatePagesStickyOffsets);
        if (pagesFilterBar && 'ResizeObserver' in window) {
            new ResizeObserver(updatePagesStickyOffsets).observe(pagesFilterBar);
        }
    }

    function initPagesSort() {
        if (!pagesSortSelect) {
            return;
        }

        var currentSort = isAllowedPagesSort(pagesSortSelect.value) ? pagesSortSelect.value : 'date';
        var currentDir = (pagesSortDirInput && isAllowedPagesSortOrder(pagesSortDirInput.value))
            ? pagesSortDirInput.value
            : defaultPagesSortOrder(currentSort);

        if (pagesSortDirInput) {
            pagesSortDirInput.value = currentDir;
        }
        updatePagesSortDirUi(currentDir);

        var hasExplicitSort = /[?&]sort=/.test(window.location.search);
        var hasExplicitDir = /[?&]dir=/.test(window.location.search);

        if (hasExplicitSort || hasExplicitDir) {
            persistPagesSort(currentSort, currentDir);
        } else {
            var stored = readStoredPagesSort();
            if (stored && (stored.sort !== currentSort || stored.dir !== currentDir)) {
                pagesSortSelect.value = stored.sort;
                if (pagesSortDirInput) {
                    pagesSortDirInput.value = stored.dir;
                }
                updatePagesSortDirUi(stored.dir);
                persistPagesSort(stored.sort, stored.dir);
                if (pagesSortForm) {
                    pagesSortForm.submit();
                    return;
                }
            } else if (stored) {
                persistPagesSort(currentSort, currentDir);
            }
        }

        pagesSortSelect.addEventListener('change', function () {
            var value = isAllowedPagesSort(pagesSortSelect.value) ? pagesSortSelect.value : 'date';
            var dir = defaultPagesSortOrder(value);
            if (pagesSortDirInput) {
                pagesSortDirInput.value = dir;
            }
            updatePagesSortDirUi(dir);
            persistPagesSort(value, dir);
            if (pagesSortForm) {
                pagesSortForm.submit();
            }
        });

        if (pagesSortDirToggle) {
            var togglePagesSortDir = function () {
                var sort = isAllowedPagesSort(pagesSortSelect.value) ? pagesSortSelect.value : 'date';
                var dir = (pagesSortDirInput && isAllowedPagesSortOrder(pagesSortDirInput.value))
                    ? pagesSortDirInput.value
                    : defaultPagesSortOrder(sort);
                var nextDir = dir === 'asc' ? 'desc' : 'asc';
                if (pagesSortDirInput) {
                    pagesSortDirInput.value = nextDir;
                }
                updatePagesSortDirUi(nextDir);
                persistPagesSort(sort, nextDir);
                if (pagesSortForm) {
                    pagesSortForm.submit();
                }
            };

            pagesSortDirToggle.addEventListener('click', togglePagesSortDir);
            pagesSortDirToggle.addEventListener('keydown', function (event) {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    togglePagesSortDir();
                }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            initPagesSort();
            initPagesStickyOffsets();
            updateBulkBar();
        });
    } else {
        initPagesSort();
        initPagesStickyOffsets();
        updateBulkBar();
    }
})();
</script>

<script>
(function () {
    'use strict';

    var modal = document.getElementById('page-import-modal');
    if (!modal) {
        return;
    }

    var form = document.getElementById('page-import-form');
    var fileInput = document.getElementById('page-import-file');
    var dropZone = document.getElementById('page-import-drop');
    var emptyInfo = document.getElementById('page-import-drop-empty');
    var fileInfo = document.getElementById('page-import-file-info');
    var fileName = document.getElementById('page-import-file-name');
    var fileSize = document.getElementById('page-import-file-size');
    var errorBox = document.getElementById('page-import-error');
    var maxSize = 2 * 1024 * 1024;
    var lastTrigger = null;

    function formatSize(bytes) {
        if (bytes === 0) {
            return '0 Б';
        }
        var units = ['Б', 'КБ', 'МБ', 'ГБ'];
        var index = Math.floor(Math.log(bytes) / Math.log(1024));
        var value = bytes / Math.pow(1024, index);
        return value.toFixed(index === 0 ? 0 : 1) + ' ' + units[index];
    }

    function showError(message) {
        if (!errorBox) {
            return;
        }
        errorBox.textContent = message;
        errorBox.classList.remove('hidden');
    }

    function clearError() {
        if (!errorBox) {
            return;
        }
        errorBox.textContent = '';
        errorBox.classList.add('hidden');
    }

    function validateFile(file) {
        if (!file) {
            return 'Файл страницы не выбран.';
        }
        if (!/\.json$/i.test(String(file.name || ''))) {
            return 'Файл должен быть в формате JSON (.json).';
        }
        if (file.size > maxSize) {
            return 'Файл слишком большой: максимум 2 МБ.';
        }
        return '';
    }

    function showEmptyState() {
        if (emptyInfo) {
            emptyInfo.classList.remove('hidden');
        }
        if (fileInfo) {
            fileInfo.classList.add('hidden');
        }
    }

    function showSelectedFile() {
        var file = fileInput && fileInput.files && fileInput.files[0];
        if (!file) {
            showEmptyState();
            return;
        }

        var error = validateFile(file);
        if (error) {
            showError(error);
            fileInput.value = '';
            showEmptyState();
            return;
        }

        clearError();
        if (fileName) {
            fileName.textContent = file.name;
        }
        if (fileSize) {
            fileSize.textContent = formatSize(file.size);
        }
        if (emptyInfo) {
            emptyInfo.classList.add('hidden');
        }
        if (fileInfo) {
            fileInfo.classList.remove('hidden');
        }
    }

    function resetForm() {
        if (form) {
            form.reset();
        }
        clearError();
        showEmptyState();
        if (dropZone) {
            dropZone.classList.remove('border-[var(--primary-color)]', 'bg-emerald-50/30');
        }
    }

    function openModal(trigger) {
        lastTrigger = trigger || null;
        resetForm();
        modal.classList.add('active');
        var closeButton = modal.querySelector('[data-page-import-close]');
        if (closeButton) {
            closeButton.focus();
        }
    }

    function closeModal() {
        modal.classList.remove('active');
        resetForm();
        if (lastTrigger && typeof lastTrigger.focus === 'function') {
            lastTrigger.focus();
        }
        lastTrigger = null;
    }

    document.addEventListener('click', function (event) {
        var target = event.target;
        if (!target) {
            return;
        }

        var openButton = target.closest ? target.closest('[data-page-import-open]') : null;
        if (openButton) {
            event.preventDefault();
            openModal(openButton);
            return;
        }

        if (target.closest && target.closest('[data-page-import-close]')) {
            event.preventDefault();
            closeModal();
            return;
        }

        if (target === modal) {
            closeModal();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && modal.classList.contains('active')) {
            event.preventDefault();
            closeModal();
        }
    });

    if (fileInput) {
        fileInput.addEventListener('change', function () {
            clearError();
            showSelectedFile();
        });
    }

    if (dropZone && fileInput) {
        ['dragenter', 'dragover'].forEach(function (eventName) {
            dropZone.addEventListener(eventName, function (event) {
                event.preventDefault();
                dropZone.classList.add('border-[var(--primary-color)]', 'bg-emerald-50/30');
            });
        });

        dropZone.addEventListener('dragleave', function (event) {
            if (!dropZone.contains(event.relatedTarget)) {
                dropZone.classList.remove('border-[var(--primary-color)]', 'bg-emerald-50/30');
            }
        });

        dropZone.addEventListener('drop', function (event) {
            event.preventDefault();
            dropZone.classList.remove('border-[var(--primary-color)]', 'bg-emerald-50/30');
            var files = event.dataTransfer && event.dataTransfer.files;
            if (!files || !files.length) {
                return;
            }
            try {
                fileInput.files = files;
                clearError();
                showSelectedFile();
            } catch (e) {
                showError('Не удалось выбрать файл перетаскиванием. Нажмите на область и выберите файл вручную.');
            }
        });
    }

    if (form) {
        form.addEventListener('submit', function (event) {
            var file = fileInput && fileInput.files && fileInput.files[0];
            var error = validateFile(file);
            if (error) {
                event.preventDefault();
                showError(error);
            }
        });
    }
})();
</script>

<?php
// Модалка корзины (в конце файла, чтобы модалка была вне основного контента)
if ($trashEnabled) {
    do_action('trash_modal', 'page', '?tab=pages');
}
?>