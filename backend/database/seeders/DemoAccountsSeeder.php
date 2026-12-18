<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class DemoAccountsSeeder extends Seeder
{
    public function run(): void
    {
        if (!app()->environment('local', 'testing')) {
            throw new RuntimeException('Demo accounts require a local or testing environment.');
        }

        DB::transaction(function () {
            $adminEmail = 'admin@demo.lms.test';
            if (DB::table('users')->where('role', 'admin')->where('email', '!=', $adminEmail)->exists()) {
                throw new RuntimeException('An administrator already exists. No accounts were changed.');
            }

            $password = Hash::make('Learn1234');
            $now = now();
            foreach (['admin' => 1, 'instructor' => 40, 'student' => 200] as $role => $count) {
                for ($i = 1; $i <= $count; $i++) {
                    $alias = $role === 'admin' ? 'admin' : sprintf('%s%03d', $role, $i);
                    $email = $alias.'@demo.lms.test';
                    $existing = DB::table('users')->where('email', $email)->first(['id', 'role']);
                    if ($existing && $existing->role !== $role) {
                        throw new RuntimeException('A demo email already has a different role.');
                    }
                    $id = $existing?->id ?? DB::table('users')->insertGetId([
                        'email' => $email, 'name' => ucfirst($role).' '.$i,
                        'role' => $role, 'status' => 'active', 'password' => $password,
                        'email_verified_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                    if ($role === 'admin') {
                        $adminId = $id;
                    }
                    if ($role === 'instructor' && !DB::table('instructor_applications')->where('user_id', $id)->exists()) {
                        DB::table('instructor_applications')->insert([
                            'user_id' => $id, 'specialization' => ['Web Development', 'Python', 'Databases', 'Mobile Development'][$i % 4],
                            'experience_years' => 2 + $i % 12, 'status' => 'approved',
                            'reviewed_by' => $adminId, 'reviewed_at' => $now,
                            'created_at' => $now, 'updated_at' => $now,
                        ]);
                    }
                }
            }
        });
    }
}
