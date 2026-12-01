<?php

namespace App\Policies;

use App\Models\FeedPurchase;
use Illuminate\Foundation\Auth\User as AuthUser;

/**
 * Every member may see the feed list (the columns with kilograms, prices and notes are hidden from
 * members in the table). Changing anything is for admins, who pass Shield's super-admin gate before
 * this policy is asked. This is deliberately not a Shield permission, so it works on a live server
 * without syncing role permissions first.
 */
class FeedPurchasePolicy
{
    public function viewAny(AuthUser $authUser): bool
    {
        return true;
    }

    public function view(AuthUser $authUser, FeedPurchase $feedPurchase): bool
    {
        return false;
    }

    public function create(AuthUser $authUser): bool
    {
        return false;
    }

    public function update(AuthUser $authUser, FeedPurchase $feedPurchase): bool
    {
        return false;
    }

    public function delete(AuthUser $authUser, FeedPurchase $feedPurchase): bool
    {
        return false;
    }

    public function deleteAny(AuthUser $authUser): bool
    {
        return false;
    }
}
