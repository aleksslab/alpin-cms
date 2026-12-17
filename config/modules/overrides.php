<?php
/**
 * Вкладка «Переопределения».
 *
 * Список строится по фактическим файлам: ядро + data/overrides/. Файлы,
 * созданные вручную по FTP, видны без регистрации.
 */

if (!defined('APP_ROOT') || empty($_SESSION['admin_auth'])) {
    die('Доступ запрещен');
}

$action = $_GET['action'] ?? 'list';

// Редактор и сравнение — отдельная страница.
if ($action === 'edit') {
    // Возврат, а не exit: config/index.php должен закрыть layout и подключить main.js.
    include __DIR__ . '/overrides/edit.php';
    return;
}

$catalog = overrides_catalog();
$summary = overrides_summary($catalog);
$token = $_SESSION['csrf_token'] ?? '';
?>

<div class="flex flex-col lg:flex-row justify-between items-start lg:items-center gap-4 mb-6">
    <div>
        <h1 class="text-3xl font-bold text-slate-800 mb-2">Переопределения</h1>
        <p class="text-slate-500 text-sm">
            Копии файлов ядра из <span class="font-mono text-xs bg-white px-1 py-0.5 rounded border border-slate-200">data/overrides/</span>.
            Обновление ядра их не затирает.
            <?php if ($summary['override'] > 0): ?>
                Переопределено: <strong class="text-slate-700"><?php echo (int)$summary['override']; ?></strong>.
            <?php endif; ?>
        </p>
    </div>
    <div class="w-full lg:w-72">
        <input type="search" id="ov-search" placeholder="Поиск по ID или названию"
               class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm text-slate-800 focus:outline-none focus:border-[var(--primary-color)]">
    </div>
</div>

<?php echo renderFlash(); ?>

<?php foreach ($catalog['types'] as $type => $group): ?>
    <?php
    $overrideCount = 0;
    foreach ($group['items'] as $item) {
        if (!empty($item['override'])) {
            $overrideCount++;
        }
    }
    ?>
    <details class="bg-white border border-slate-200 rounded-2xl overflow-hidden mb-3" data-override-section <?php echo $overrideCount > 0 ? 'open' : ''; ?>>
        <summary class="px-5 py-4 cursor-pointer select-none flex flex-wrap items-center justify-between gap-2 hover:bg-slate-50/60">
            <span class="text-sm font-bold text-slate-800"><?php echo e($group['label']); ?></span>
            <span class="text-[11px] text-slate-400">
                <?php echo count($group['items']); ?> файлов · переопределено <?php echo $overrideCount; ?>
            </span>
        </summary>

        <div class="border-t border-slate-100">
            <?php if (empty($group['items'])): ?>
                <p class="px-5 py-4 text-sm text-slate-400">Нет файлов.</p>
            <?php else: ?>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-[10px] font-bold text-slate-400 uppercase tracking-wider border-b border-slate-100">
                                <th class="text-left px-5 py-2">ID</th>
                                <th class="text-left px-5 py-2">Название</th>
                                <th class="text-left px-5 py-2">Статус</th>
                                <th class="text-right px-5 py-2">Действия</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($group['items'] as $item): ?>
                                <?php
                                $searchText = mb_strtolower($item['id'] . ' ' . $item['name']);
                                if ($item['override'] && $item['core']) {
                                    $status = 'переопределён';
                                    $statusClass = 'bg-emerald-50 text-emerald-700 border-emerald-100';
                                } elseif ($item['override']) {
                                    $status = 'свой файл';
                                    $statusClass = 'bg-amber-50 text-amber-700 border-amber-100';
                                } else {
                                    $status = 'ядро';
                                    $statusClass = 'bg-slate-50 text-slate-500 border-slate-200';
                                }
                                ?>
                                <tr class="border-b border-slate-50 last:border-0" data-override-row data-search="<?php echo e($searchText); ?>">
                                    <td class="px-5 py-3 font-mono text-xs text-slate-600"><?php echo e($item['id']); ?></td>
                                    <td class="px-5 py-3 font-semibold text-slate-700"><?php echo e($item['name']); ?></td>
                                    <td class="px-5 py-3">
                                        <span class="inline-flex px-2 py-0.5 rounded-full text-[10px] font-bold border <?php echo $statusClass; ?>">
                                            <?php echo e($status); ?>
                                        </span>
                                    </td>
                                    <td class="px-5 py-3">
                                        <div class="flex items-center justify-end gap-2 flex-wrap">
                                            <?php if ($item['override']): ?>
                                                <a href="?tab=overrides&action=edit&rel=<?php echo rawurlencode($item['relative']); ?>"
                                                   class="px-3 py-1.5 text-xs font-bold border border-slate-200 text-slate-600 rounded-lg hover:bg-slate-50 transition">
                                                    Редактировать
                                                </a>
                                                <?php if ($item['core']): ?>
                                                    <a href="?tab=overrides&action=edit&view=diff&rel=<?php echo rawurlencode($item['relative']); ?>"
                                                       class="px-3 py-1.5 text-xs font-bold border border-slate-200 text-slate-600 rounded-lg hover:bg-slate-50 transition">
                                                        Сравнить
                                                    </a>
                                                <?php endif; ?>
                                                <form method="POST" action="?tab=overrides" class="inline">
                                                    <input type="hidden" name="csrf_token" value="<?php echo e($token); ?>">
                                                    <input type="hidden" name="relative" value="<?php echo e($item['relative']); ?>">
                                                    <button type="submit" name="override_delete" value="1"
                                                            onclick="return confirm('Удалить переопределение? Вернётся файл ядра.')"
                                                            class="px-3 py-1.5 text-xs font-bold border border-rose-100 text-rose-500 rounded-lg hover:bg-rose-50 transition">
                                                        Удалить
                                                    </button>
                                                </form>
                                            <?php elseif ($item['core']): ?>
                                                <form method="POST" action="?tab=overrides" class="inline">
                                                    <input type="hidden" name="csrf_token" value="<?php echo e($token); ?>">
                                                    <input type="hidden" name="relative" value="<?php echo e($item['relative']); ?>">
                                                    <button type="submit" name="override_create" value="1"
                                                            class="px-3 py-1.5 text-xs font-bold bg-[var(--primary-color)] text-white rounded-lg hover:bg-[var(--primary-dark)] transition">
                                                        Переопределить
                                                    </button>
                                                </form>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </details>
<?php endforeach; ?>

<?php if (!empty($catalog['other'])): ?>
    <details class="bg-white border border-amber-200 rounded-2xl overflow-hidden mb-3">
        <summary class="px-5 py-4 cursor-pointer select-none flex flex-wrap items-center justify-between gap-2 hover:bg-amber-50/40">
            <span class="text-sm font-bold text-amber-800">Прочее (<?php echo count($catalog['other']); ?>)</span>
            <span class="text-[11px] text-amber-600">файлы вне ожидаемой структуры</span>
        </summary>
        <div class="border-t border-amber-100 p-5">
            <p class="text-xs text-amber-700 mb-3">
                Эти файлы лежат в <span class="font-mono">data/overrides/</span>, но не похожи на переопределение
                известного файла ядра. Проверьте их вручную.
            </p>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-[10px] font-bold text-slate-400 uppercase tracking-wider border-b border-slate-100">
                            <th class="text-left px-3 py-2">Путь</th>
                            <th class="text-right px-3 py-2">Размер</th>
                            <th class="text-right px-3 py-2">Изменён</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($catalog['other'] as $file): ?>
                            <tr class="border-b border-slate-50 last:border-0">
                                <td class="px-3 py-2 font-mono text-xs text-slate-600"><?php echo e($file['relative']); ?></td>
                                <td class="px-3 py-2 text-right text-xs text-slate-500"><?php echo function_exists('formatSize') ? e(formatSize($file['size'])) : (int)$file['size'] . ' B'; ?></td>
                                <td class="px-3 py-2 text-right text-xs text-slate-500"><?php echo date('d.m.Y H:i', $file['modified']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </details>
<?php endif; ?>

<script src="js/overrides.js?v=<?php echo @filemtime(APP_ROOT . '/config/js/overrides.js'); ?>"></script>
