<?php /** Ürün formunun içinde. @var array $fields */
$lines = implode("\n", array_map(fn($f) => $f['label'] . ' | ' . ($f['type'] === 'file' ? 'dosya' : 'metin') . ($f['required'] ? ' | zorunlu' : ''), $fields)); ?>
<section class="card">
    <h2>Müşteriden istenecek bilgiler</h2>
    <p class="muted small">Sepete eklerken müşterinin dolduracağı alanlar (en fazla 5). Her satıra: <b>Etiket | metin</b> ya da <b>Etiket | dosya</b>, zorunluysa sonuna <b>| zorunlu</b>. Dosya: JPG, PNG, PDF, en fazla 5 MB.</p>
    <textarea name="product_fields" rows="3" placeholder="Robotunuzun modeli | metin | zorunlu&#10;Arızalı parçanın fotoğrafı | dosya"><?= e($lines) ?></textarea>
</section>
