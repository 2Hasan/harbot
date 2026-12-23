<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seeds no account. Every account can open the panel, so one with a known password would let anyone in. The owner
     * is created on the install page or with admin:create (§11).
     */
    public function run(): void {}
}
