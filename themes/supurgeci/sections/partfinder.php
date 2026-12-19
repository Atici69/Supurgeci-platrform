<?php /** @var \Sp\Modules\Storefront\Storefront $store */
if (!app()->container->has('compat')) {
    return;
}
?>
<div class="container finder-wrap"><?= $this->insert('partials/partfinder', ['store' => $store]) ?></div>
