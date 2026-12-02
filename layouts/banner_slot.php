<?php
// layouts/banner_slot.php - Komponen Banner Dinamis Per Halaman berdasarkan `banners.tipe`

if (!function_exists('render_banner_slot')) {
    function render_banner_slot(string $tipe): void {
        global $pdo;
        $allowedTipes = ['slider', 'banner_kegiatan', 'banner_program', 'banner_donasi'];
        if (!in_array($tipe, $allowedTipes, true) || !isset($pdo)) {
            return;
        }

        try {
            $stmt = $pdo->prepare("SELECT * FROM banners WHERE tipe = ? AND is_active = 1 ORDER BY urutan ASC, id DESC");
            $stmt->execute([$tipe]);
            $items = $stmt->fetchAll();
        } catch (Exception $e) {
            return;
        }

        if (empty($items)) {
            return;
        }

        $isSingle = count($items) === 1;
        $gridClass = $isSingle ? 'grid-cols-1' : 'grid-cols-1 md:grid-cols-2';
        ?>
        <div class="grid <?= $gridClass ?> gap-5">
            <?php foreach ($items as $b):
                $href = !empty($b['link_url']) ? app_url($b['link_url']) : '';
                $imgSrc = upload_url($b['gambar'] ?? '');
            ?>
                <div class="group relative rounded-3xl overflow-hidden border border-antique-300/60 shadow-sm bg-cypress-950 <?= $isSingle ? 'h-48 sm:h-56 md:h-64' : 'h-48 sm:h-52' ?>">
                    <?php if ($imgSrc !== ''): ?>
                        <img src="<?= e($imgSrc) ?>"
                             alt="<?= e($b['judul']) ?>"
                             class="w-full h-full object-cover group-hover:scale-105 transition duration-500">
                    <?php endif; ?>
                    <div class="absolute inset-0 bg-gradient-to-r from-cypress-950/90 via-cypress-950/65 to-cypress-950/25 flex items-center">
                        <div class="p-6 sm:p-8 max-w-2xl space-y-2.5 text-white">
                            <h3 class="font-classic text-lg sm:text-2xl font-bold leading-snug text-white drop-shadow-xs">
                                <?= e($b['judul']) ?>
                            </h3>
                            <?php if (!empty($b['subjudul'])): ?>
                                <p class="text-xs sm:text-sm text-stone-200 line-clamp-2 leading-relaxed">
                                    <?= e($b['subjudul']) ?>
                                </p>
                            <?php endif; ?>
                            <?php if ($href !== '' && $href !== '#'): ?>
                                <div class="pt-1">
                                    <a href="<?= e($href) ?>"
                                       class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-antique-500 hover:bg-antique-600 text-cypress-950 font-bold text-xs shadow-sm transition">
                                        <span>Selengkapnya</span>
                                        <i class="fa-solid fa-arrow-right text-[10px]"></i>
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php
    }
}
