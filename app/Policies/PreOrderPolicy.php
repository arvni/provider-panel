<?php

namespace App\Policies;

use App\Models\PreOrder;
use App\Models\User;

class PreOrderPolicy
{
    /** A center sees and acts on its own pre-orders only. */
    public function view(User $user, PreOrder $preOrder): bool
    {
        return $user->hasAccess('PreOrder.Index') && $preOrder->isOwnedBy($user);
    }

    public function act(User $user, PreOrder $preOrder): bool
    {
        return $user->hasAccess('PreOrder.Create') && $preOrder->isOwnedBy($user);
    }

    /** Approve, partly approve or reject a quotation. Granted per user, not by the provider role. */
    public function approveFinance(User $user, PreOrder $preOrder): bool
    {
        return $user->hasAccess('PreOrder.Approve Finance') && $preOrder->isOwnedBy($user);
    }
}
