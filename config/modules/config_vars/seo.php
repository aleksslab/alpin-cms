<!-- СЕКЦИЯ: SEO настройки -->
<div class="border border-slate-200 rounded-2xl overflow-hidden">
    <div class="section-header bg-slate-50 px-4 py-3 border-b border-slate-100 flex items-center justify-between cursor-pointer hover:bg-slate-100/50 transition-colors" onclick="window.toggleSection(this)">
        <div class="flex items-center gap-3">
            <span class="section-arrow icon-chevron-right text-xs text-slate-400"></span>
            <span class="text-sm font-bold text-slate-700">SEO настройки</span>
            <span class="text-[10px] text-slate-400">(meta-теги, sitemap, robots)</span>
        </div>
    </div>
    <div class="section-content p-6 bg-slate-50 hidden">
        <div class="space-y-5">
            <div class="editor-row">
                <div class="editor-field">
                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Meta Title</label>
                    <input type="text" name="set_meta_title" value="<?php echo e($metaTitle); ?>" class="w-full px-5 py-3.5 bg-white border border-slate-200 rounded-xl text-base text-slate-800 focus:outline-none focus:border-[var(--primary-color)]" placeholder="Название компании - описание" />
                    <p class="text-[10px] text-slate-400 mt-1 flex items-center justify-between gap-2">
                        <span>Рекомендуемая длина: 50-60 символов</span>
                        <span class="js-seo-counter whitespace-nowrap" data-field="set_meta_title" data-max="60"></span>
                    </p>
                </div>
                <div class="editor-field">
                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Meta Keywords</label>
                    <input type="text" name="set_meta_keywords" value="<?php echo e($metaKeywords); ?>" class="w-full px-5 py-3.5 bg-white border border-slate-200 rounded-xl text-base text-slate-800 focus:outline-none focus:border-[var(--primary-color)]" placeholder="ключевое слово 1, ключевое слово 2" />
                    <p class="text-[10px] text-slate-400 mt-1">Ключевые слова через запятую</p>
                </div>
            </div>

            <div class="editor-row">
                <div class="editor-field">
                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Meta Description</label>
                    <textarea name="set_meta_description" rows="3" class="w-full px-5 py-3.5 bg-white border border-slate-200 rounded-xl text-base text-slate-800 focus:outline-none focus:border-[var(--primary-color)]" placeholder="Краткое описание сайта для поисковых систем"><?php echo e($metaDesc); ?></textarea>
                    <p class="text-[10px] text-slate-400 mt-1 flex items-center justify-between gap-2">
                        <span>Рекомендуемая длина: 150-160 символов</span>
                        <span class="js-seo-counter whitespace-nowrap" data-field="set_meta_description" data-max="160"></span>
                    </p>
                </div>
            </div>

            <div class="editor-row">
                <div class="editor-field">
                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-1">Страница 404</label>
                    <select name="set_page_404_id" class="w-full px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm focus:outline-none focus:border-[var(--primary-color)]">
                        <option value="">— Встроенный шаблон —</option>
                        <?php
                        // Страница, которая отдаётся с кодом 404. В sitemap
                        // и поиск не попадает: isPageNoindex() считает её служебной.
                        $page404Id = (string)($settingsData['page_404_id'] ?? '');
                        $page404Options = getPagesList();
                        usort($page404Options, function ($a, $b) {
                            return strcmp((string)$a['title'], (string)$b['title']);
                        });
                        foreach ($page404Options as $pageOption):
                        ?>
                            <option value="<?php echo e($pageOption['id']); ?>" <?php echo $pageOption['id'] === $page404Id ? 'selected' : ''; ?>>
                                <?php echo e($pageOption['title']); ?>
                                (<?php echo e(!empty($pageOption['slug']) ? '/' . $pageOption['slug'] : '/'); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <p class="text-[10px] text-slate-400 mt-1">Отдаётся при несуществующем адресе. Не попадает в sitemap и поиск по сайту. Пусто — встроенный шаблон.</p>
                </div>
            </div>

            <!-- Технический SEO (плагин seo-tools) -->
            <?php render_plugin_settings('seo', 'after'); ?>
        </div>
    </div>
</div>