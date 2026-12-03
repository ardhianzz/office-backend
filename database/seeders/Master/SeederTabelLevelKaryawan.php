<?php
namespace Database\Seeders\Master;

use Illuminate\Support\Facades\DB;
use Illuminate\Database\Seeder;

class SeederTabelLevelKaryawan extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        DB::connection('master_sys')->statement("TRUNCATE TABLE ONLY sys.level_karyawan RESTART IDENTITY CASCADE");
        DB::connection('master_sys')->table('level_karyawan')->insert([
            [ 'nama' => 'Staf', 'id' => 1 ],
            [ 'nama' => 'Staf Senior', 'id' => 2 ],
            [ 'nama' => 'Supervisor Junior', 'id' => 3 ],
            [ 'nama' => 'Supervisor', 'id' => 4 ],
            [ 'nama' => 'Supervisor Senior', 'id' => 5 ],
            [ 'nama' => 'Asisten Manager', 'id' => 6 ],
            [ 'nama' => 'Staf Ahli', 'id' => 7 ],
            [ 'nama' => 'Manager', 'id' => 8 ],
            [ 'nama' => 'Staf Ahli Senior', 'id' => 9 ],
            [ 'nama' => 'General Manager', 'id' => 10 ],
            [ 'nama' => 'Top Management', 'id' => 11 ],
        ]);
    }
}
