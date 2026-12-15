<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $central = config('tenancy.central_connection', 'central');
        $connection = DB::connection($central);

        $users = $connection->table('users')
            ->where('username', 'admin')
            ->where('email', 'like', '%@admin.checador.local')
            ->get(['id', 'username', 'email']);

        foreach ($users as $user) {
            $membership = $connection->table('user_company')
                ->join('companies', 'companies.id', '=', 'user_company.company_id')
                ->where('user_company.user_id', $user->id)
                ->where('user_company.role', 'admin')
                ->first(['companies.slug']);

            if ($membership === null || blank($membership->slug)) {
                continue;
            }

            $candidate = $membership->slug.'-admin';
            $suffix = 2;

            while ($connection->table('users')->where('username', $candidate)->where('id', '!=', $user->id)->exists()) {
                $candidate = $membership->slug.'-admin-'.$suffix;
                $suffix++;
            }

            $connection->table('users')->where('id', $user->id)->update([
                'username' => $candidate,
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        // Renaming bootstrap usernames back to the shared `admin` value is not safe.
    }
};
