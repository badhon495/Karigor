<?php

namespace App\Models;

use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Eloquent\Model;

class Admin extends Model
{
    /** The pages of the dashboard. */
    public const TABS = [
        'day' => 'Day',
        'appointments' => 'Appointments',
        'issues' => 'Customer issues',
        'mechanics' => 'Mechanics',
        'days-off' => 'Days off',
        'blocked' => 'Blocked',
        'admins' => 'Admins',
        'log' => 'Log',
    ];

    protected $fillable = ['name', 'email', 'password', 'header_tabs'];

    protected $hidden = ['password'];

    /** Checked against the table, so a deleted admin or a changed password ends other sessions too. */
    public static function current(): ?self
    {
        $admin = session('admin_id') ? self::find(session('admin_id')) : null;

        return $admin && ! $admin->isLeftFromDemo() && hash_equals($admin->password, (string) session('admin_hash')) ? $admin : null;
    }

    /** The two pages this admin wants in the header. */
    public function headerTabs(): array
    {
        $tabs = array_values(array_intersect($this->header_tabs ?? [], array_keys(self::TABS)));

        return count($tabs) === 2 ? $tabs : ['day', 'issues'];
    }

    /** Its password is public, so the demo admin stops working when demo mode is switched off. */
    public function isLeftFromDemo(): bool
    {
        return ! config('app.demo') && $this->email === DatabaseSeeder::ADMIN_EMAIL;
    }

    protected function casts(): array
    {
        return ['password' => 'hashed', 'header_tabs' => 'array'];
    }
}
