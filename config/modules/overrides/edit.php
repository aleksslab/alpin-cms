<?php
/**
 * Редактор и сравнение переопределения.
 *
 * Отдельная страница (не модалка): на мобиле тот же редактор на всю ширину,
 * сравнение — построчный diff одной колонкой.
 */

if (!defined('APP_ROOT') || empty($_SESSION['admin_auth'])) {
    die('Доступ запрещен');
}

$relative = overrides_normalize((string)($_GET['rel'] ?? ''));

if (!overrides_allowed($relative) || !override_exists($relative)) {
    setFlash('Переопределение не найдено.', 'error');
    header('Location: ?tab=overrides');
    exit;
}

$overridePath = overrides_abs($relative);
$content = (string)@file_get_contents($overridePath);

$corePath = APP_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relative);
$coreContent = is_file($corePath) ? (string)@file_get_contents($corePath) : null;

$view = (($_GET['view'] ?? '') === 'diff' && $coreContent !== null) ? 'diff' : 'editor';

$typeLabel = 'Файл';
if (strpos($relative, 'modules/') === 0) {
    $typeLabel = 'Модуль';
} elseif (strpos($relative, 'templates/headers/') === 0) {
    $typeLabel = 'Хедер';
} elseif (strpos($relative, 'templates/footers/') === 0) {
    $typeLabel = 'Футер';
} elseif ($relative === 'templates/404.php') {
    $typeLabel = 'Страница 404';
} elseif (strpos($relative, 'templates/') === 0) {
    $typeLabel = 'Шаблон';
}

$token = $_SESSION['csrf_token'] ?? '';
$back = '?tab=overrides&action=edit&rel=' . rawurlencode($relative);
$diffUrl = $back . '&view=diff';
$editorUrl = $back;
$diff = $view === 'diff' ? overrides_diff_lines((string)$coreContent, $content) : [];
$isPhp = substr($relative, -4) === '.php';

// Дифф для двух видов: одна колонка на мобиле, сплит на широких экранах.
$diffUnified = [];
$diffSplit = [];
$hunkCount = 0;

if ($view === 'diff') {
    $hunk = 0;
    $inHunk = false;
    $i = 0;
    $total = count($diff);

    while ($i < $total) {
        $line = $diff[$i];

        if ($line['type'] === 'same') {
            $inHunk = false;
            $diffUnified[] = ['type' => 'same', 'text' => $line['text'], 'hunk' => 0, 'start' => false];
            $diffSplit[] = [
                'left'  => ['type' => 'same', 'text' => $line['text']],
                'right' => ['type' => 'same', 'text' => $line['text']],
                'hunk'  => 0,
                'start' => false,
            ];
            $i++;
            continue;
        }

        if (!$inHunk) {
            $hunk++;
            $inHunk = true;
        }

        // Блок изменений: в сплит-виде удалённые и добавленные строки
        // встают в одну строку — ядро слева, override справа.
        $dels = [];
        $adds = [];
        $firstUnifiedIdx = count($diffUnified);

        while ($i < $total && $diff[$i]['type'] !== 'same') {
            if ($diff[$i]['type'] === 'del') {
                $dels[] = $diff[$i]['text'];
            } else {
                $adds[] = $diff[$i]['text'];
            }
            $diffUnified[] = [
                'type'  => $diff[$i]['type'],
                'text'  => $diff[$i]['text'],
                'hunk'  => $hunk,
                'start' => false,
            ];
            $i++;
        }

        $diffUnified[$firstUnifiedIdx]['start'] = true;

        $rows = max(count($dels), count($adds));
        for ($k = 0; $k < $rows; $k++) {
            $diffSplit[] = [
                'left'  => isset($dels[$k]) ? ['type' => 'del', 'text' => $dels[$k]] : null,
                'right' => isset($adds[$k]) ? ['type' => 'add', 'text' => $adds[$k]] : null,
                'hunk'  => $hunk,
                'start' => $k === 0,
            ];
        }
    }

    $hunkCount = $hunk;
}
?>

<div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4 mb-6">
    <div class="flex items-start gap-3">
        <a href="?tab=overrides" class="text-slate-500 hover:text-slate-800 transition-colors mt-1" title="К списку">
            <span class="icon-arrow-left text-lg"></span>
        </a>
        <div>
            <h1 class="text-2xl font-bold text-slate-800">
                <?php echo e($typeLabel); ?>: <?php echo e(basename($relative)); ?>
            </h1>
            <p class="text-xs text-slate-400 font-mono mt-1"><?php echo e($relative); ?></p>
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-2 w-full lg:w-auto">
        <a href="<?php echo e($editorUrl); ?>"
           class="px-3 py-2 text-xs font-bold rounded-lg border transition <?php echo $view === 'editor' ? 'border-[var(--primary-color)] text-[var(--primary-color)] bg-white' : 'border-slate-200 text-slate-600 hover:bg-slate-50'; ?>">
            Редактор
        </a>
        <?php if ($coreContent !== null): ?>
            <a href="<?php echo e($diffUrl); ?>"
               class="px-3 py-2 text-xs font-bold rounded-lg border transition <?php echo $view === 'diff' ? 'border-[var(--primary-color)] text-[var(--primary-color)] bg-white' : 'border-slate-200 text-slate-600 hover:bg-slate-50'; ?>">
                Сравнение
            </a>
        <?php endif; ?>
        <?php if ($view === 'editor'): ?>
            <button type="submit" form="override-form"
                    class="px-4 py-2 text-xs font-bold bg-[var(--primary-color)] text-white rounded-lg hover:bg-[var(--primary-dark)] transition">
                Сохранить
            </button>
        <?php endif; ?>
    </div>
</div>

<?php echo renderFlash(); ?>

<style>
    /* Ограниченная высота: шапка с кнопками всегда на виду, контент скроллится внутри. */
    .ov-panel { height: calc(100vh - 370px); min-height: 300px; display: flex; flex-direction: column; }
    @supports (height: 100dvh) { .ov-panel { height: calc(100dvh - 370px); } }
    .ov-panel-head { flex: 0 0 auto; }
    .ov-panel-scroll { flex: 1 1 auto; min-height: 0; overflow: auto; }
    .ov-panel-editor { flex: 1 1 auto; min-height: 0; display: flex; flex-direction: column; }
    .ov-panel-editor-body { flex: 1 1 auto; min-height: 0; position: relative; }
    .ov-panel-editor-body > textarea,
    #override-editor { position: absolute; inset: 0; width: 100%; height: 100%; }
    .ov-panel-editor-body > textarea { resize: none; }
    [data-diff-view] [data-hunk].diff-current { box-shadow: inset 3px 0 0 var(--primary-color); }
</style>

<?php if ($view === 'diff'): ?>
    <div class="bg-white border border-slate-200 rounded-2xl overflow-hidden ov-panel">
        <div class="ov-panel-head px-5 py-3 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2">
            <span class="text-sm font-bold text-slate-700">Сравнение с ядром</span>
            <div class="flex flex-wrap items-center gap-3">
                <?php if ($hunkCount > 0): ?>
                    <div class="flex items-center gap-1.5">
                        <span class="text-[11px] text-slate-400 font-mono" data-diff-counter>1 / <?php echo (int)$hunkCount; ?></span>
                        <button type="button" data-diff-prev title="Предыдущее изменение" aria-label="Предыдущее изменение"
                                class="w-7 h-7 flex items-center justify-center rounded-lg border border-slate-200 text-slate-500 hover:bg-slate-50 hover:text-slate-800 transition">
                            <span class="icon-chevron-up text-sm"></span>
                        </button>
                        <button type="button" data-diff-next title="Следующее изменение" aria-label="Следующее изменение"
                                class="w-7 h-7 flex items-center justify-center rounded-lg border border-slate-200 text-slate-500 hover:bg-slate-50 hover:text-slate-800 transition">
                            <span class="icon-chevron-down text-sm"></span>
                        </button>
                    </div>
                <?php endif; ?>
                <span class="text-[11px] text-slate-400">
                    <span class="text-rose-500">−</span> только в ядре ·
                    <span class="text-emerald-600">+</span> только в override
                </span>
            </div>
        </div>

        <?php if ($hunkCount === 0): ?>
            <div class="ov-panel-head px-5 py-2 bg-emerald-50/60 text-emerald-800 text-xs border-b border-emerald-100">
                Файлы совпадают — изменений нет.
            </div>
        <?php endif; ?>

        <div class="ov-panel-scroll">
            <!-- Мобила и узкие окна: одна колонка -->
            <pre data-diff-view="unified" class="text-xs leading-5 font-mono p-4 overflow-x-auto m-0 xl:hidden"><?php
        foreach ($diffUnified as $line) {
            $type = $line['type'];
            if ($type === 'add') {
                $class = 'bg-emerald-50 text-emerald-800';
                $prefix = '+';
            } elseif ($type === 'del') {
                $class = 'bg-rose-50 text-rose-800';
                $prefix = '-';
            } else {
                $class = 'text-slate-600';
                $prefix = ' ';
            }
            $attrs = '';
            if ($line['hunk'] > 0) {
                $attrs = ' data-hunk="' . (int)$line['hunk'] . '"';
                if ($line['start']) {
                    $attrs .= ' data-hunk-start';
                }
            }
            echo '<span class="block ' . $class . '"' . $attrs . '>' . e($prefix . $line['text']) . '</span>';
        }
        ?></pre>

        <!-- Широкие экраны: сплит ядро / override -->
        <div data-diff-view="split" class="hidden xl:block text-xs leading-5 font-mono">
            <div class="grid grid-cols-2 sticky top-0 z-10 border-b border-slate-100 bg-slate-50 text-[10px] font-bold uppercase tracking-wider text-slate-400">
                <div class="px-4 py-2 border-r border-slate-100">Ядро</div>
                <div class="px-4 py-2">Переопределение</div>
            </div>
            <?php foreach ($diffSplit as $row): ?>
                <?php
                $attrs = '';
                if ($row['hunk'] > 0) {
                    $attrs = ' data-hunk="' . (int)$row['hunk'] . '"';
                    if ($row['start']) {
                        $attrs .= ' data-hunk-start';
                    }
                }
                ?>
                <div class="grid grid-cols-2 border-b border-slate-50 last:border-0"<?php echo $attrs; ?>>
                    <?php if ($row['left'] === null): ?>
                        <div class="px-4 py-0.5 min-w-0 whitespace-pre-wrap break-words border-r border-slate-100 bg-slate-50/40"></div>
                    <?php elseif ($row['left']['type'] === 'del'): ?>
                        <div class="px-4 py-0.5 min-w-0 whitespace-pre-wrap break-words border-r border-slate-100 bg-rose-50 text-rose-800">- <?php echo e($row['left']['text']); ?></div>
                    <?php else: ?>
                        <div class="px-4 py-0.5 min-w-0 whitespace-pre-wrap break-words border-r border-slate-100 text-slate-600">  <?php echo e($row['left']['text']); ?></div>
                    <?php endif; ?>

                    <?php if ($row['right'] === null): ?>
                        <div class="px-4 py-0.5 min-w-0 whitespace-pre-wrap break-words bg-slate-50/40"></div>
                    <?php elseif ($row['right']['type'] === 'add'): ?>
                        <div class="px-4 py-0.5 min-w-0 whitespace-pre-wrap break-words bg-emerald-50 text-emerald-800">+ <?php echo e($row['right']['text']); ?></div>
                    <?php else: ?>
                        <div class="px-4 py-0.5 min-w-0 whitespace-pre-wrap break-words text-slate-600">  <?php echo e($row['right']['text']); ?></div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        </div>
    </div>
<?php else: ?>
    <form id="override-form" method="POST" action="?tab=overrides">
        <input type="hidden" name="csrf_token" value="<?php echo e($token); ?>">
        <input type="hidden" name="override_save" value="1">
        <input type="hidden" name="relative" value="<?php echo e($relative); ?>">

        <div class="bg-white border border-slate-200 rounded-2xl overflow-hidden ov-panel">
            <div class="ov-panel-editor">
                <div class="ov-panel-editor-body" id="override-editor-wrap">
                    <textarea id="override-content" name="content" data-mode="<?php echo $isPhp ? 'ace/mode/php' : 'ace/mode/text'; ?>"
                              class="font-mono text-xs text-slate-800 focus:outline-none"><?php echo e($content); ?></textarea>
                    <div id="override-editor" class="hidden w-full"></div>
                </div>
            </div>
        </div>
    </form>

    <script src="js/ace/ace.js" type="text/javascript" charset="utf-8"></script>
    <script src="js/ace/mode-php.js" type="text/javascript" charset="utf-8"></script>
    <script src="js/ace_snippets.js?v=<?php echo @filemtime(APP_ROOT . '/config/js/ace_snippets.js'); ?>" type="text/javascript" charset="utf-8"></script>
<?php endif; ?>

<script src="js/overrides.js?v=<?php echo @filemtime(APP_ROOT . '/config/js/overrides.js'); ?>"></script>
