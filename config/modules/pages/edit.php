<?php
// --- config/modules/pages/edit.php ---
if (!defined('APP_ROOT') || empty($_SESSION['admin_auth'])) {
    die('Доступ запрещен');
}

$action = $_GET['action'] ?? 'create';
$pageId = $_GET['id'] ?? '';

$isEdit = ($action === 'edit' && !empty($pageId));
$editPage = null;

if ($isEdit) {
    $editPage = loadPageById($pageId);
    if (!$editPage) {
        header('Location: ?tab=pages');
        exit;
    }
}

$token = $_SESSION['csrf_token'] ?? '';

// Флаг «главная» живёт только в форме: кнопка баннера переключает hidden
// `home_action`, а применяется он при сохранении. Не сохранили — ничего
// не изменилось. Автоматически главную не назначаем: она может быть не нужна.
$homePageId = getHomePageId();
$homeExists = $homePageId !== '' && file_exists(DATA_DIR . 'pages/' . $homePageId . '.json');
// Баннер только пока главной нет: на создании и на опубликованной странице.
// У черновика баннера нет, иначе он может «случайно» стать главной.
$offerHome = !$homeExists
    && (!$isEdit || (($editPage['status'] ?? '') === 'published'));

$pageTitle = $isEdit ? ($editPage['title'] ?? '') : ($_POST['title'] ?? '');
$pageSlug = $isEdit ? ($editPage['slug'] ?? '') : ($_POST['slug'] ?? '');
$pageStatus = $isEdit ? ($editPage['status'] ?? 'draft') : ($_POST['status'] ?? 'draft');
$pagePublishAt   = $isEdit ? ($editPage['publish_at'] ?? null)   : null;
$pageUnpublishAt = $isEdit ? ($editPage['unpublish_at'] ?? null) : null;
// Конвертируем Unix timestamp в формат datetime-local (Y-m-d\TH:i)
$publishAtValue   = $pagePublishAt   ? date('Y-m-d\TH:i', (int)$pagePublishAt)   : '';
$unpublishAtValue = $pageUnpublishAt ? date('Y-m-d\TH:i', (int)$pageUnpublishAt) : '';

// Планирование доступно, только если активен плагин автопубликации.
$schedulingEnabled = isPageSchedulingEnabled();
// Запланированную страницу без плагина показываем черновиком: поля «По расписанию»
// в форме нет, и предпросмотр должен совпадать с тем, что уйдёт в POST.
$statusForUi = (!$schedulingEnabled && $pageStatus === 'scheduled') ? 'draft' : $pageStatus;
$pageMetaDesc = $isEdit ? ($editPage['meta']['description'] ?? '') : ($_POST['meta_description'] ?? '');
$pageMetaKeywords = $isEdit ? ($editPage['meta']['keywords'] ?? '') : ($_POST['meta_keywords'] ?? '');

$rowsJson = $_POST['rows_json'] ?? '';
$rows = [];
if (!empty($rowsJson)) {
    $rows = json_decode($rowsJson, true);
    if (!is_array($rows)) {
        $rows = [];
    }
} elseif ($isEdit && !empty($editPage['rows'])) {
    $rows = $editPage['rows'];
}

$formTitle = $isEdit ? 'Редактирование страницы' : 'Создание страницы';
$formAction = $isEdit ? 'edit' : 'create';
$submitButtonText = $isEdit ? 'Сохранить изменения' : 'Создать страницу';
$formActionUrl = '?tab=pages&action=' . $formAction . ($isEdit ? '&id=' . $pageId : '');
?>

<div class="flex items-center gap-4 mb-6">
    <a href="?tab=pages" class="text-slate-500 hover:text-slate-800 transition-colors">
        <span class="icon-arrow-left text-lg"></span>
    </a>
    <div>
        <h1 class="text-3xl font-bold text-slate-800 mb-2 flex flex-col items-start gap-2">
            <span><?php echo e($formTitle); ?></span>
            <?php if ($isEdit && !empty($pageTitle)): ?>
                <span class="text-base font-medium text-slate-500 bg-slate-100 px-4 py-1.5 rounded-full max-w-full break-words leading-snug">
                    <?php echo e($pageTitle); ?>
                </span>
            <?php endif; ?>
        </h1>
        <p class="text-slate-500 text-sm"><?php echo $isEdit ? 'Редактируйте содержимое страницы.' : 'Заполните поля для создания новой страницы.'; ?></p>
    </div>
</div>

<?php echo renderFlash(); ?>

<!-- Баннер восстановления черновика (localStorage) -->
<div id="page-draft-banner" class="hidden mb-4 bg-amber-50 border border-amber-200 rounded-2xl p-4 flex flex-col sm:flex-row sm:items-center gap-3 justify-between" role="status" aria-live="polite">
    <div class="flex items-start gap-3">
        <span class="icon-history text-amber-600 text-xl shrink-0"></span>
        <div>
            <p class="text-sm font-semibold text-amber-900">Найден несохранённый черновик</p>
            <p class="text-xs text-amber-700/80 mt-0.5" id="page-draft-time"></p>
        </div>
    </div>
    <div class="flex items-center gap-2 shrink-0">
        <button type="button" id="page-draft-restore" class="px-4 py-2 bg-amber-600 text-white text-sm font-bold rounded-xl hover:bg-amber-700 transition-all">
            Восстановить
        </button>
        <button type="button" id="page-draft-discard" class="px-4 py-2 bg-white border border-amber-200 text-amber-800 text-sm font-bold rounded-xl hover:bg-amber-100 transition-all">
            Удалить
        </button>
    </div>
</div>

<!-- ===== ФОРМА СТРАНИЦЫ ===== -->
<form method="POST" action="<?php echo $formActionUrl; ?>" class="space-y-6" id="page-edit-form" novalidate data-save-guard>
    <input type="hidden" name="csrf_token" value="<?php echo $token; ?>">
    <input type="hidden" name="save_page" value="1">
    <input type="hidden" name="page_action" value="<?php echo $formAction; ?>">
    <?php if ($isEdit): ?>
        <input type="hidden" name="page_id" value="<?php echo e($pageId); ?>">
    <?php endif; ?>
    <input type="hidden" name="rows_json" id="rows-json-input" value='<?php echo htmlspecialchars(json_encode($rows, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8'); ?>'>
    <input type="hidden" name="home_action" id="home-action-input" value="">

    <?php if ($offerHome): ?>
        <div class="flex flex-col sm:flex-row sm:items-center gap-4 justify-between bg-emerald-50 border border-emerald-100 rounded-2xl px-5 py-4">
            <div>
                <p id="home-flag-title" class="text-sm font-semibold text-emerald-800">Главная страница не выбрана</p>
                <p id="home-flag-hint" class="text-xs text-emerald-700/80 mt-0.5">Нажмите «Сделать главной» и сохраните страницу — она откроется по адресу /.</p>
            </div>
            <button type="button" id="home-flag-btn" data-mode="set"
                    class="shrink-0 px-4 py-2 rounded-xl font-bold transition bg-[var(--primary-color)] text-white hover:bg-[var(--primary-dark)]">
                Сделать главной
            </button>
        </div>
    <?php endif; ?>
    
    <!-- ===== АККОРДЕОН ===== -->
    <div id="page-sections" class="space-y-3">
        
        <!-- СЕКЦИЯ 1: Основные настройки (ОТКРЫТА) -->
        <div class="border border-slate-200 rounded-2xl overflow-hidden">
            <div class="section-header bg-slate-50 px-4 py-3 border-b border-slate-100 flex items-center justify-between cursor-pointer hover:bg-slate-100/50 transition-colors" onclick="window.toggleSection(this)">
                <div class="flex items-center gap-3">
                    <span class="section-arrow icon-chevron-down text-xs text-slate-400"></span>
                    <span class="text-sm font-bold text-slate-700">Основные настройки</span>
                    <span class="text-[10px] text-slate-400">(заголовок, ЧПУ, статус)</span>
                </div>
            </div>
            <div class="section-content p-6 bg-slate-50">
                <div class="space-y-5">
                    <div class="editor-row" style="align-items: flex-start !important;">
                        <div class="editor-field">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Заголовок страницы <span class="text-rose-500">*</span></label>
                            <input type="text" name="title" value="<?php echo e($pageTitle); ?>" required placeholder="Например: О компании" class="w-full px-5 py-3.5 bg-white border border-slate-200 rounded-xl text-base text-slate-800 focus:outline-none focus:border-[var(--primary-color)]">
                            <p class="text-[10px] text-slate-400 mt-1 flex items-center justify-between gap-2">
                                <span>Рекомендуется до 60 символов.</span>
                                <span class="js-seo-counter whitespace-nowrap" data-field="title" data-max="60"></span>
                            </p>
                        </div>
                        <div class="editor-field">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">ЧПУ (Slug) <span class="text-rose-500">*</span></label>
                            <input type="text" name="slug" id="slug-input" value="<?php echo e($pageSlug); ?>" placeholder="about" class="w-full px-5 py-3.5 bg-white border border-slate-200 rounded-xl text-base text-slate-800 font-mono focus:outline-none focus:border-[var(--primary-color)]">
                            <div class="text-[10px] text-slate-400 mt-1">Только латиница, цифры, дефис и подчёркивание. Будет использован в URL: <span id="slug-preview" class="text-[var(--primary-color)] font-semibold">/<?php echo e($pageSlug); ?></span></div>
                            <div id="slug-status" class="js-slug-status text-[10px] mt-0.5" aria-live="polite"></div>
                        </div>
                    </div>
                    
                    <div class="editor-row" style="align-items: flex-start !important;">
                        <div class="editor-field">
                            <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Статус публикации</label>

                            <div class="grid grid-cols-2 gap-2 mb-4 lg:flex lg:flex-wrap">
                                <label class="js-status-radio min-w-0 inline-flex flex-col sm:flex-row items-center justify-center text-center sm:text-left gap-1 sm:gap-2 px-1 sm:px-3 py-2 sm:py-2.5 bg-white border border-slate-200 rounded-xl cursor-pointer hover:border-[var(--primary-color)] transition-all <?php echo $statusForUi === 'draft' ? 'border-[var(--primary-color)] bg-emerald-50/30' : ''; ?>">
                                    <input type="radio" name="status" value="draft" <?php echo $statusForUi === 'draft' ? 'checked' : ''; ?> class="w-4 h-4 text-[var(--primary-color)] flex-shrink-0" onchange="toggleStatusFields()">
                                    <span class="min-w-0 text-[11px] sm:text-sm font-medium text-slate-700 leading-tight break-words">Черновик</span>
                                </label>

                                <?php if ($schedulingEnabled): ?>
                                <label class="js-status-radio min-w-0 inline-flex flex-col sm:flex-row items-center justify-center text-center sm:text-left gap-1 sm:gap-2 px-1 sm:px-3 py-2 sm:py-2.5 bg-white border border-slate-200 rounded-xl cursor-pointer hover:border-[var(--primary-color)] transition-all <?php echo $statusForUi === 'scheduled' ? 'border-[var(--primary-color)] bg-emerald-50/30' : ''; ?>">
                                    <input type="radio" name="status" value="scheduled" <?php echo $statusForUi === 'scheduled' ? 'checked' : ''; ?> class="w-4 h-4 text-[var(--primary-color)] flex-shrink-0" onchange="toggleStatusFields()">
                                    <span class="min-w-0 text-[11px] sm:text-sm font-medium text-slate-700 leading-tight break-words">По расписанию</span>
                                </label>
                                <?php endif; ?>

                                <label class="js-status-radio min-w-0 inline-flex flex-col sm:flex-row items-center justify-center text-center sm:text-left gap-1 sm:gap-2 px-1 sm:px-3 py-2 sm:py-2.5 bg-white border border-slate-200 rounded-xl cursor-pointer hover:border-[var(--primary-color)] transition-all <?php echo $statusForUi === 'published' ? 'border-[var(--primary-color)] bg-emerald-50/30' : ''; ?>">
                                    <input type="radio" name="status" value="published" <?php echo $statusForUi === 'published' ? 'checked' : ''; ?> class="w-4 h-4 text-[var(--primary-color)] flex-shrink-0" onchange="toggleStatusFields()">
                                    <span class="min-w-0 text-[11px] sm:text-sm font-medium text-slate-700 leading-tight break-words">Опубли&shy;кована</span>
                                </label>

                                <label class="js-status-radio min-w-0 inline-flex flex-col sm:flex-row items-center justify-center text-center sm:text-left gap-1 sm:gap-2 px-1 sm:px-3 py-2 sm:py-2.5 bg-white border border-slate-200 rounded-xl cursor-pointer hover:border-[var(--primary-color)] transition-all <?php echo $statusForUi === 'archived' ? 'border-[var(--primary-color)] bg-emerald-50/30' : ''; ?>">
                                    <input type="radio" name="status" value="archived" <?php echo $statusForUi === 'archived' ? 'checked' : ''; ?> class="w-4 h-4 text-[var(--primary-color)] flex-shrink-0" onchange="toggleStatusFields()">
                                    <span class="min-w-0 text-[11px] sm:text-sm font-medium text-slate-700 leading-tight break-words">Снята с публикации</span>
                                </label>
                            </div>

                            <?php if (!$schedulingEnabled && $pageStatus === 'scheduled'): ?>
                            <div class="flex items-start gap-2 p-3 bg-amber-50 border border-amber-200 rounded-xl max-w-xl">
                                <span class="icon-clock text-amber-600 mt-0.5 flex-shrink-0"></span>
                                <p class="text-xs text-amber-800 leading-relaxed">
                                    Плагин «Автопубликация» отключён. Страница была запланирована<?php echo $pagePublishAt ? ' на <strong>' . e(date('d.m.Y H:i', (int)$pagePublishAt)) . '</strong>' : ''; ?>,
                                    но опубликовать её сейчас некому. При сохранении она станет черновиком.
                                </p>
                            </div>
                            <?php endif; ?>

                            <?php if (!$schedulingEnabled && $pageStatus === 'published' && $pageUnpublishAt && (int)$pageUnpublishAt > time()): ?>
                            <div class="flex items-start gap-2 p-3 bg-amber-50 border border-amber-200 rounded-xl max-w-xl">
                                <span class="icon-clock text-amber-600 mt-0.5 flex-shrink-0"></span>
                                <p class="text-xs text-amber-800 leading-relaxed">
                                    Плагин «Автопубликация» отключён, но у страницы сохранена дата снятия —
                                    <strong><?php echo e(date('d.m.Y H:i', (int)$pageUnpublishAt)); ?></strong>.
                                    Сайт скроет страницу в этот момент, изменить дату сейчас нельзя.
                                    При сохранении дата будет сброшена.
                                </p>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php if ($schedulingEnabled): ?>
                    <!-- Даты: отдельная строка, видимость через JS -->
                    <div id="js-dates-row">
                        <div class="editor-row" style="align-items: flex-start !important;">
                            <div class="editor-field" id="js-publish-at-field">
                                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">
                                    Опубликовать <span class="text-rose-500 js-required-star">*</span>
                                </label>
                                <input type="datetime-local"
                                       name="publish_at"
                                       id="publish-at-input"
                                       value="<?php echo e($publishAtValue); ?>"
                                       class="w-full px-5 py-3.5 bg-white border border-slate-200 rounded-xl text-base text-slate-800 focus:outline-none focus:border-[var(--primary-color)]">
                                <p class="text-[10px] text-slate-400 mt-1">Дата и время автоматической публикации.</p>
                            </div>

                            <div class="editor-field" id="js-unpublish-at-field">
                                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Снять с публикации</label>
                                <input type="datetime-local"
                                       name="unpublish_at"
                                       id="unpublish-at-input"
                                       value="<?php echo e($unpublishAtValue); ?>"
                                       class="w-full px-5 py-3.5 bg-white border border-slate-200 rounded-xl text-base text-slate-800 focus:outline-none focus:border-[var(--primary-color)]">
                                <p class="text-[10px] text-slate-400 mt-1">Оставьте пустым, если снимать не нужно.</p>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>
                    <?php if ($isEdit): ?>
                    <?php do_action('edit_page_preview_block', $editPage, $pageId); ?>

                    <?php do_action('edit_page_history_block', $editPage); ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- СЕКЦИЯ 2: SEO-настройки (ЗАКРЫТА) -->
        <div class="border border-slate-200 rounded-2xl overflow-hidden">
            <div class="section-header bg-slate-50 px-4 py-3 border-b border-slate-100 flex items-center justify-between cursor-pointer hover:bg-slate-100/50 transition-colors" onclick="window.toggleSection(this)">
                <div class="flex items-center gap-3">
                    <span class="section-arrow icon-chevron-right text-xs text-slate-400"></span>
                    <span class="text-sm font-bold text-slate-700">SEO-настройки</span>
                    <span class="text-[10px] text-slate-400">(meta-описание, ключевые слова)</span>
                </div>
            </div>
            <div class="section-content p-6 bg-slate-50 hidden">
                <div class="space-y-5">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Meta-описание</label>
                        <textarea name="meta_description" rows="3" placeholder="Краткое описание страницы для поисковых систем" class="w-full px-5 py-3.5 bg-white border border-slate-200 rounded-xl text-base text-slate-800 focus:outline-none focus:border-[var(--primary-color)] resize-y"><?php echo e($pageMetaDesc); ?></textarea>
                        <p class="text-[10px] text-slate-400 mt-1 flex items-center justify-between gap-2">
                            <span>Рекомендуемая длина: 150-160 символов.</span>
                            <span class="js-seo-counter whitespace-nowrap" data-field="meta_description" data-max="160"></span>
                        </p>
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Ключевые слова</label>
                        <input type="text" name="meta_keywords" value="<?php echo e($pageMetaKeywords); ?>" placeholder="ключевое слово, фраза, ещё фраза" class="w-full px-5 py-3.5 bg-white border border-slate-200 rounded-xl text-base text-slate-800 focus:outline-none focus:border-[var(--primary-color)]">
                        <p class="text-[10px] text-slate-400 mt-1">Ключевые слова через запятую.</p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- СЕКЦИЯ 3: Конструктор страницы (ЗАКРЫТА) -->
        <div class="border border-slate-200 rounded-2xl overflow-hidden">
            <div class="section-header bg-slate-50 px-4 py-3 border-b border-slate-100 flex items-center justify-between cursor-pointer hover:bg-slate-100/50 transition-colors" onclick="window.toggleSection(this)">
                <div class="flex items-center gap-3">
                    <span class="section-arrow icon-chevron-right text-xs text-slate-400"></span>
                    <span class="text-sm font-bold text-slate-700">Конструктор страницы</span>
                    <span class="text-[10px] text-slate-400">(ряды, колонки, модули)</span>
                </div>
            </div>
            <div class="section-content hidden">
                <?php 
                $constructorPage = $editPage;
                $renderConstructorOnly = true;
                include __DIR__ . '/constructor.php'; 
                ?>
            </div>
        </div>
        
    </div>
    <!-- ===== КОНЕЦ АККОРДЕОНА ===== -->
    
    <div id="js-page-save-bar" class="sticky bottom-0 z-40 -mx-6 md:-mx-10 -mb-6 md:-mb-10 px-6 md:px-10 pt-2.5 flex items-center justify-between gap-3 bg-white border-t border-slate-200 rounded-b-[2.5rem] shadow-[0_-8px_24px_-16px_rgba(15,23,42,0.25)]"
         style="padding-bottom: calc(0.625rem + env(safe-area-inset-bottom));">
        <a href="?tab=pages" id="page-cancel-link" class="flex-1 sm:flex-none px-5 py-2.5 border border-slate-200 text-slate-700 text-sm font-bold rounded-xl hover:bg-slate-50 hover:border-slate-300 transition-all text-center whitespace-nowrap">Отмена</a>
        <span class="js-unsaved-indicator hidden inline-flex absolute -top-3 left-1/2 -translate-x-1/2 px-3 py-1 text-[11px] font-semibold text-amber-700 bg-amber-50 border border-amber-200 rounded-full shadow-sm items-center gap-1.5 whitespace-nowrap" role="status" aria-live="polite">
            <span class="w-2 h-2 rounded-full bg-amber-500"></span>
            Изменено, не сохранено
        </span>
        <button type="submit" class="flex-1 sm:flex-none bg-[var(--primary-color)] text-white font-bold px-6 sm:px-8 py-2.5 rounded-xl hover:bg-[var(--primary-dark)] transition-all shadow-lg shadow-[var(--primary-color)]/20 text-sm whitespace-nowrap">
            <span class="sm:hidden"><?php echo e($isEdit ? 'Сохранить' : 'Создать'); ?></span>
            <span class="hidden sm:inline"><?php echo e($submitButtonText); ?></span>
        </button>
    </div>
</form>
<!-- ===== КОНЕЦ ФОРМЫ ===== -->

<?php if ($offerHome): ?>
<script>
/**
 * Кнопка баннера «главная» только переключает флаг формы.
 * Само назначение применяется при сохранении страницы.
 */
(function () {
    'use strict';
    var btn = document.getElementById('home-flag-btn');
    var input = document.getElementById('home-action-input');
    var titleEl = document.getElementById('home-flag-title');
    var hintEl = document.getElementById('home-flag-hint');
    if (!btn || !input || !titleEl || !hintEl) {
        return;
    }

    var active = false;
    var baseTitle = titleEl.textContent;
    var baseHint = hintEl.textContent;
    var offLabel = btn.textContent.trim();

    btn.addEventListener('click', function () {
        active = !active;
        input.value = active ? 'set' : '';

        // Главной может быть только опубликованная страница: при включении
        // флага переключаем статус на «Опубликована» (это видно в форме).
        if (active) {
            var published = document.querySelector('input[name="status"][value="published"]');
            if (published && !published.checked) {
                published.click();
            }
        }

        titleEl.textContent = active ? 'Будет назначена главной' : baseTitle;
        hintEl.textContent = active
            ? 'Сохраните страницу, чтобы назначить её главной. Повторное нажатие отменит.'
            : baseHint;
        btn.textContent = active ? 'Отменить' : offLabel;
        btn.classList.toggle('ring-2', active);
        btn.classList.toggle('ring-slate-300', active);
    });
})();
</script>
<?php endif; ?>

<!-- ===== МОДАЛКИ (ВНЕ ФОРМЫ) ===== -->
<?php 
include __DIR__ . '/modals.php'; 
?>

<!-- ===== МОДАЛКА ИСТОРИИ (плагин history) ===== -->
<?php
if ($isEdit) {
    do_action('edit_page_modals', $pageId);
}
?>

<!-- ===== ПОДКЛЮЧЕНИЕ СКРИПТОВ ===== -->
<?php do_action('edit_page_scripts', $pageId, $isEdit); ?>
<script src="js/main.js?v=<?php echo filemtime('js/main.js'); ?>"></script>
<script src="js/pages.js?v=<?php echo filemtime('js/pages.js'); ?>"></script>