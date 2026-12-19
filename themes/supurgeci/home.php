<?php
/** Ana sayfa: bölümler panelden (Vitrin › Ana sayfa) sıralanır. @var \Sp\Modules\Storefront\Storefront $store */
$this->extend('layout', ['title' => $title, 'description' => $description, 'canonical' => $canonical]);
foreach ($store->sections() as $section) {
    $file = 'sections/' . preg_replace('/[^a-z]/', '', $section['type']);
    if ($this->exists($file)) {
        echo $this->insert($file, ['section' => $section, 'store' => $store]);
    }
}
