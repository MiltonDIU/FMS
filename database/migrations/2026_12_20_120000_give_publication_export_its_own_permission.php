<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Export:Publication, for the Export Publications and Export by Author buttons.
 *
 * They were shown to everyone holding ViewAny:Publication, the teacher role
 * included, and the export ignored whose publications they were: any teacher
 * could download every publication with its incentive amounts and author
 * emails. The roles that held ViewAny:Publication keep the button, except
 * teacher. More roles can be given it from the roles screen.
 *
 * RolePermissionsSeeder grants the same for a fresh install; this is here
 * because deploys run migrations and never seeders.
 */
return new class extends Migration
{
    private const PERMISSION = 'Export:Publication';

    private const ROLES = [
        'super_admin', 'admin', 'registrar', 'research_team',
        'dean', 'associate_dean', 'head', 'associate_head',
    ];

    public function up(): void
    {
        Permission::firstOrCreate(['name' => self::PERMISSION, 'guard_name' => 'web']);

        foreach (self::ROLES as $roleName) {
            Role::where('name', $roleName)->where('guard_name', 'web')->first()?->givePermissionTo(self::PERMISSION);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Permission::where('name', self::PERMISSION)->where('guard_name', 'web')->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
