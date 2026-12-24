<?php
if (!defined('APP_ROOT') || empty($_SESSION['admin_auth'])) { die('Доступ запрещен'); }

$targetSubFolder = preg_replace('/[^a-z0-9_-]/i', '', $mediaTargetFolder ?? '');
$scanRoot = isset($scanRoot) && $scanRoot === true;

if ($scanRoot) {
    $imagesDir = APP_ROOT;
    $baseUrl = '';
    $displayPath = 'корень сайта';
} else {
    $imagesDir = APP_ROOT . DIRECTORY_SEPARATOR . 'images';
    if (!empty($targetSubFolder)) { 
        $imagesDir .= DIRECTORY_SEPARATOR . $targetSubFolder; 
    }
    $baseUrl = 'images/' . (!empty($targetSubFolder) ? $targetSubFolder . '/' : '');
    $displayPath = '/images/' . (!empty($targetSubFolder) ? $targetSubFolder . '/' : '');
}

$serverImages = [];
if (!is_dir($imagesDir)) { mkdir($imagesDir, 0755, true); }

$files = scandir($imagesDir);
foreach ($files as $file) {
    if ($file === '.' || $file === '..') continue;
    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'svg', 'ico'])) {
        $serverImages[] = $baseUrl . $file;
    }
}
?>

<!-- Окно полного просмотра (ZOOM) -->
<div id="carousel-zoom-modal" class="zoom-modal-backdrop animate-fade-in" onclick="closeZoomModal()">
    <img id="zoom-modal-target-img" class="zoom-modal-img" src="" alt="Увеличенное изображение">
</div>

<!-- Контейнер основного медиа-менеджера -->
<div id="media-modal" class="modal-backdrop-fixed animate-fade-in" 
     data-folder="<?php echo e($targetSubFolder); ?>"      
     data-root="<?php echo $scanRoot ? '1' : '0'; ?>">
    <div class="modal-content-card flex-col">
        
        <div class="p-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/50 flex-shrink-0">
            <div>
                <h3 class="text-base font-bold text-slate-800">Выбор изображения</h3>
                <p class="text-xs text-slate-400 my-1">Выберите файл из галереи сервера или загрузите новый</p>
            </div>
            <button type="button" onclick="closeMediaModal()" class="w-12 h-12 flex items-center justify-center bg-white border border-slate-200 text-slate-400 rounded-lg hover:text-slate-600 transition-all cursor-pointer">
                <span class="icon-x text-xl"></span>
            </button>
        </div>

        <div class="p-4 border-b border-slate-100 bg-slate-50/20 shrink-0">
            <div class="px-4 py-2 border border-dashed border-slate-200 rounded-xl bg-white modal-upload-inline-bar">
                <div class="flex items-center gap-3">
                    <div class="modal-upload-icon-box">
                        <span class="icon-plus text-base"></span>
                    </div>
                    <div class="modal-upload-text-block">
                        <p class="text-xs font-bold text-slate-700 my-1">Перетащите изображения сюда, нажмите или загрузите по ссылке</p>
                        <p class="text-[10px] text-slate-400 my-1" style="margin-bottom: .25rem;">Разрешенные типы файлов: JPG, PNG, WEBP, SVG, ICO</p>
                    </div>
                </div>
                <label class="modal-upload-btn-action">
                    <span id="js-modal-upload-label">Обзор...</span>
                    <input type="file" id="modal-file-input" onchange="uploadImageFromDevice()" class="hidden" accept="image/*" multiple>
                </label>
            </div>
            <div class="modal-upload-url-row">
                <input type="url" id="modal-image-url-input" class="modal-upload-url-input" placeholder="https://example.com/image.jpg"
                       autocomplete="off" spellcheck="false" aria-label="Ссылка на изображение">
                <button type="button" id="modal-image-url-btn" class="modal-upload-btn-action modal-upload-url-btn"
                        onclick="uploadImageFromUrl()" title="Скачать изображение по ссылке в выбранную папку">
                    <span class="icon-link text-sm"></span>
                    <span class="js-url-btn-label">Загрузить по ссылке</span>
                </button>
            </div>
            <div id="upload-error-msg" class="hidden mt-2 p-2 text-sm font-semibold text-rose-800 bg-rose-50 border border-rose-200 rounded-xl animate-fade-in"></div>
        </div>

        <div class="media-scroll-zone">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 mb-2">
                <h4 class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">
                    Доступные файлы (<?php echo e($scanRoot ? 'корень сайта' : $displayPath); ?>)
                    <span id="js-media-count" class="normal-case tracking-normal font-semibold">Файлов: <?php echo count($serverImages); ?></span>
                </h4>
                <div class="relative w-full sm:w-56">
                    <span class="icon-search absolute left-2.5 top-1/2 -translate-y-1/2 text-xs text-slate-400 pointer-events-none"></span>
                    <input type="search" id="js-media-search" class="w-full h-8 pl-8 pr-3 text-xs bg-white border border-slate-200 rounded-lg focus:outline-none focus:border-[var(--primary-color)]" placeholder="Поиск по имени файла" autocomplete="off" aria-label="Поиск по имени файла">
                </div>
            </div>
            <div id="media-grid" class="media-preview-grid">
                <?php if (empty($serverImages)): ?>
                    <p id="empty-grid-msg" class="text-slate-400 text-xs col-span-full py-12 text-center w-full block">Изображений в этой папке пока нет.</p>
                <?php else: ?>
                    <?php foreach ($serverImages as $imgUrl):
                        $ext = strtolower(pathinfo($imgUrl, PATHINFO_EXTENSION));
                        $displayExt = strtoupper($ext);
                    ?>
                        <div class="media-preview-item group js-media-item" data-url="<?php echo e($imgUrl); ?>">
                            <img src="<?php echo $scanRoot ? '/' : '../'; ?><?php echo e($imgUrl); ?>" alt="<?php echo e(basename($imgUrl)); ?>" loading="lazy" decoding="async" class="w-full h-full object-contain group-hover:scale-105 transition-all duration-300">
                            <!-- Плашка с расширением -->
                            <div class="absolute bottom-2 right-2 bg-black/70 text-white text-[9px] font-bold px-2 py-0.5 rounded-md backdrop-blur-sm">
                                <?php echo e($displayExt); ?>
                            </div>
                            <!-- Размеры изображения (заполняются media_modal.js) -->
                            <span class="js-media-dims absolute bottom-2 left-2 hidden bg-black/70 text-white text-[9px] font-bold px-2 py-0.5 rounded-md backdrop-blur-sm"></span>
                            <div class="absolute inset-0 bg-slate-900/20 opacity-0 group-hover:opacity-100 transition-all flex items-center justify-center">
                                <span class="px-2 py-1 bg-white text-slate-800 text-[10px] font-bold rounded-lg shadow border border-slate-100">Выбрать</span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
                <p id="js-media-no-results" class="hidden text-slate-400 text-xs col-span-full py-12 text-center w-full">Ничего не найдено.</p>
            </div>
        </div>

    </div>
</div>

<script src="js/media_modal.js?v=<?php echo filemtime('js/media_modal.js'); ?>" type="text/javascript"></script>