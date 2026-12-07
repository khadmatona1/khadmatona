<?php

namespace App\Core\Auth\Application;

use App\Core\Auth\Domain\Contracts\UserRepositoryInterface;
use App\Models\User;
use Spatie\Permission\Models\Permission;

/**
 * Admin creating *someone else's* account - unlike RegisterUserAction (which
 * also logs the caller in as the new user), this never touches the current
 * session and assigns a role up front.
 */
class CreateUserAction
{
    public function __construct(private readonly UserRepositoryInterface $users) {}

    /**
     * @param  array{name: string, email: string, password: string, role: string, can_publish_social?: bool, contact_id?: int|null}  $data
     */
    public function execute(array $data): User
    {
        /** @var User $user */
        $user = $this->users->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'contact_id' => $data['contact_id'] ?? null,
        ]);

        $user->assignRole($data['role']);

        if (array_key_exists('can_publish_social', $data)) {
            $data['can_publish_social']
                ? $user->givePermissionTo(Permission::findOrCreate('manage-social-posts', 'web'))
                : $user->revokePermissionTo(Permission::findOrCreate('manage-social-posts', 'web'));
        }

        // create() doesn't reflect column defaults the database applied
        // server-side (locale/theme_preference) - refresh so the response
        // reflects the real stored values, matching RegisterUserAction.
        $user->refresh();

        return $user;
    }
}
