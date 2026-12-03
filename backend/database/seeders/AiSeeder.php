<?php

namespace Database\Seeders;

use App\Modules\Ai\Models\AiConfiguration;
use Illuminate\Database\Seeder;

class AiSeeder extends Seeder
{
    public function run(): void
    {
        AiConfiguration::current();
    }
}
