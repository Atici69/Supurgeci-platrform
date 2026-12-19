<?php /** Ölçüm kodları: ziyaretçi çerezleri kabul edene kadar hiçbiri yüklenmez. @var array $ids */ ?>
<script>
window.spConsent = function () { try { return localStorage.getItem('sp-cookie') === 'yes'; } catch (e) { return false; } };
window.spQueue = window.spQueue || [];
window.spTrack = function (name, data) { window.spQueue.push([name, data]); if (window.spSend) window.spSend(name, data); };
</script>
