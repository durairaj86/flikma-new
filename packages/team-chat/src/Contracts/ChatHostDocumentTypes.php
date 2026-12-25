<?php

namespace Durai\TeamChat\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Optional, next to ChatHost: lets "/" in the composer offer a menu of modules (Job, Customer, Invoice ...) and then search
 * only that module. A host without it keeps the "#" search over everything.
 */
interface ChatHostDocumentTypes
{
    /** Modules the user may link, in menu order: ['type', 'label', 'icon' (Bootstrap icon class)]. */
    public function documentTypes(Authenticatable $user): array;

    /** Records of one module matching $search; an empty $search lists the latest ones. Same card shape as ChatHost::documents(). */
    public function documentsOfType(Authenticatable $user, string $type, string $search): array;
}
