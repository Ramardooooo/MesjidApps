<?php
// layouts/banner_slot.php - Carousel Banner Promo Full-Width per Halaman (`banners.tipe`)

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

        $slotId = 'bannerSlot_' . preg_replace('/[^a-z0-9]/i', '', $tipe) . '_' . random_int(100, 999);
        $total  = count($items);
        ?>
        <div id="<?= e($slotId) ?>" class="group relative rounded-2xl sm:rounded-3xl overflow-hidden shadow-md border border-antique-300/60 bg-cypress-950 select-none">
            <!-- Track Carousel -->
            <div class="banner-track flex transition-transform duration-700 ease-out" style="transform: translateX(0%);">
                <?php foreach ($items as $b):
                    $href   = !empty($b['link_url']) ? app_url($b['link_url']) : '';
                    $imgSrc = upload_url($b['gambar'] ?? '');
                    $hasLink = ($href !== '' && $href !== '#');
                ?>
                    <div class="relative w-full shrink-0 h-44 sm:h-56 md:h-64 lg:h-72 overflow-hidden">
                        <?php if ($hasLink): ?>
                            <a href="<?= e($href) ?>" class="block w-full h-full relative">
                        <?php endif; ?>

                        <?php if ($imgSrc !== ''): ?>
                            <img src="<?= e($imgSrc) ?>"
                                 alt="<?= e($b['judul']) ?>"
                                 class="w-full h-full object-cover object-center transition-transform duration-700 group-hover:scale-[1.02]">
                        <?php else: ?>
                            <div class="w-full h-full pattern-arabesque-dark bg-cypress-950"></div>
                        <?php endif; ?>

                        <!-- Overlay Gradasi Halus di Bawah agar Teks Selalu Terbaca Tanpa Menutupi Gambar -->
                        <div class="absolute inset-0 bg-gradient-to-t from-black/75 via-black/20 to-transparent"></div>

                        <!-- Konten Caption Bawah -->
                        <div class="absolute inset-x-0 bottom-0 p-4 sm:p-6 md:p-7 flex flex-col sm:flex-row sm:items-end justify-between gap-3">
                            <div class="max-w-2xl space-y-1">
                                <h3 class="text-base sm:text-xl md:text-2xl font-bold text-white leading-snug drop-shadow-sm line-clamp-1">
                                    <?= e($b['judul']) ?>
                                </h3>
                                <?php if (!empty($b['subjudul'])): ?>
                                    <p class="text-[11px] sm:text-xs md:text-sm text-white/85 line-clamp-1 sm:line-clamp-2 drop-shadow-xs">
                                        <?= e($b['subjudul']) ?>
                                    </p>
                                <?php endif; ?>
                            </div>

                            <?php if ($hasLink): ?>
                                <span class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-antique-500 hover:bg-antique-400 text-cypress-950 font-bold text-xs shadow-md shrink-0 w-fit transition">
                                    <span>Lihat Detail</span>
                                    <i class="fa-solid fa-arrow-right text-[10px]"></i>
                                </span>
                            <?php endif; ?>
                        </div>

                        <?php if ($hasLink): ?>
                            </a>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($total > 1): ?>
                <!-- Panah Kiri / Kanan (Muncul Saat Hover di Desktop) -->
                <button type="button" aria-label="Banner sebelumnya"
                        class="banner-prev opacity-0 group-hover:opacity-100 hidden sm:flex absolute left-3 top-1/2 -translate-y-1/2 z-20 w-9 h-9 rounded-full bg-white/85 hover:bg-white text-cypress-950 items-center justify-center shadow-lg transition-all duration-200 backdrop-blur-xs">
                    <i class="fa-solid fa-chevron-left text-xs"></i>
                </button>
                <button type="button" aria-label="Banner berikutnya"
                        class="banner-next opacity-0 group-hover:opacity-100 hidden sm:flex absolute right-3 top-1/2 -translate-y-1/2 z-20 w-9 h-9 rounded-full bg-white/85 hover:bg-white text-cypress-950 items-center justify-center shadow-lg transition-all duration-200 backdrop-blur-xs">
                    <i class="fa-solid fa-chevron-right text-xs"></i>
                </button>

                <!-- Dots Indikator Melayang di Bawah Tengah -->
                <div class="absolute bottom-2.5 sm:bottom-3 left-1/2 -translate-x-1/2 z-20 flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-black/30 backdrop-blur-xs">
                    <?php for ($i = 0; $i < $total; $i++): ?>
                        <button type="button" data-dot="<?= $i ?>" aria-label="Slide <?= $i + 1 ?>"
                                class="banner-dot h-1.5 rounded-full transition-all duration-300 <?= $i === 0 ? 'w-5 bg-white' : 'w-1.5 bg-white/50 hover:bg-white/80' ?>"></button>
                    <?php endfor; ?>
                </div>

                <script>
                (function() {
                    var root = document.getElementById('<?= e($slotId) ?>');
                    if (!root) return;
                    var track = root.querySelector('.banner-track');
                    var dots  = root.querySelectorAll('.banner-dot');
                    var prev  = root.querySelector('.banner-prev');
                    var next  = root.querySelector('.banner-next');
                    var total = <?= $total ?>;
                    var idx   = 0;
                    var timer = null;
                    var touchStartX = 0;

                    function go(n) {
                        idx = (n + total) % total;
                        track.style.transform = 'translateX(-' + (idx * 100) + '%)';
                        dots.forEach(function(d, i) {
                            if (i === idx) {
                                d.classList.add('w-5', 'bg-white');
                                d.classList.remove('w-1.5', 'bg-white/50');
                            } else {
                                d.classList.remove('w-5', 'bg-white');
                                d.classList.add('w-1.5', 'bg-white/50');
                            }
                        });
                    }

                    function start() {
                        stop();
                        timer = setInterval(function() { go(idx + 1); }, 4500);
                    }
                    function stop() {
                        if (timer) { clearInterval(timer); timer = null; }
                    }

                    if (prev) prev.addEventListener('click', function(e) { e.preventDefault(); go(idx - 1); start(); });
                    if (next) next.addEventListener('click', function(e) { e.preventDefault(); go(idx + 1); start(); });
                    dots.forEach(function(d) {
                        d.addEventListener('click', function(e) {
                            e.preventDefault();
                            go(parseInt(this.getAttribute('data-dot'), 10) || 0);
                            start();
                        });
                    });

                    // Swipe gesture untuk HP
                    root.addEventListener('touchstart', function(e) {
                        touchStartX = e.changedTouches[0].screenX;
                        stop();
                    }, { passive: true });
                    root.addEventListener('touchend', function(e) {
                        var diff = e.changedTouches[0].screenX - touchStartX;
                        if (Math.abs(diff) > 40) {
                            go(diff < 0 ? idx + 1 : idx - 1);
                        }
                        start();
                    }, { passive: true });

                    root.addEventListener('mouseenter', stop);
                    root.addEventListener('mouseleave', start);
                    start();
                })();
                </script>
            <?php endif; ?>
        </div>
        <?php
    }
}
