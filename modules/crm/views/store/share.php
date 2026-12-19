<?php /** @var array $links @var string $url */ ?>
<div class="share">
    <span class="muted small">Paylaş:</span>
    <?php foreach ($links as $name => $href): ?><a href="<?= e($href) ?>" target="_blank" rel="noopener nofollow" class="share-btn"><?= e($name) ?></a><?php endforeach; ?>
    <button type="button" class="share-btn" data-copy="<?= e($url) ?>" onclick="navigator.clipboard&&navigator.clipboard.writeText(this.dataset.copy).then(()=>{this.textContent='Kopyalandı'})">Bağlantıyı kopyala</button>
</div>
