<?php
declare(strict_types=1);

namespace Sp\Modules\System;

use Sp\Core\Http\Request;
use Sp\Core\Http\Response;

/** Panelin üst çubuğundaki arama: JSON (yazarken açılan liste) ya da sonuç sayfası (Enter, JavaScript kapalıysa). */
final class SearchController extends AdminController
{
    public function index(Request $r): Response
    {
        $q = mb_substr(trim($r->str('q')), 0, 100);
        $groups = (new AdminSearch($this->app))->search($q, $this->menu());
        if ($r->str('bicim') === 'json' || $r->wantsJson()) {
            return Response::json(['q' => $q, 'groups' => $groups]);
        }
        return $this->page('system::search', 'Arama', ['q' => $q, 'groups' => $groups, 'min' => AdminSearch::MIN_LENGTH]);
    }
}
