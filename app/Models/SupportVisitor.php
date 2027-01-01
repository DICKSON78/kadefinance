<?php

namespace App\Models;

/**
 * The platform owner while they look inside an institution. It is the same row of users, seen for one
 * request with a role of that institution, so every page and menu answers as it does for its own staff.
 * Made by App\Http\Middleware\InsideForSupport, which also undoes whatever such a request writes.
 */
class SupportVisitor extends User
{
    public const NAME = 'FedhaDesk Support';

    protected $table = 'users';

    public static function of(User $owner, Institution $institution, Role $role): self
    {
        $visitor = (new self)->forceFill([
            'id' => $owner->id, 'name' => self::NAME, 'username' => 'fedhadesk-support', 'email' => $owner->email,
            'account_type' => 'Staff', 'institution_id' => $institution->id, 'is_active' => true,
        ])->syncOriginal();
        $visitor->exists = true;

        return $visitor->setRelation('roles', $visitor->newCollection([$role]))->setRelation('institution', $institution);
    }

    public function getMorphClass(): string
    {
        return User::class;
    }

    public function getForeignKey(): string
    {
        return 'user_id';
    }
}
