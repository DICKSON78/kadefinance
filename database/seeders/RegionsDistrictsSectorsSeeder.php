<?php

namespace Database\Seeders;

use App\Models\District;
use App\Models\Region;
use App\Models\Sector;
use Illuminate\Database\Seeder;

class RegionsDistrictsSectorsSeeder extends Seeder
{
    public function run(): void
    {
        $regions = [
            'Arusha' => ['Arusha', 'Meru', 'Ngorongoro', 'Karatu', 'Longido', 'Monduli'],
            'Dar es Salaam' => ['Ilala', 'Kinondoni', 'Temeke', 'Ubungo', 'Kigamboni', 'Kivukoni'],
            'Dodoma' => ['Dodoma', 'Bahi', 'Chamwino', 'Kondoa', 'Mpwapwa', 'Kongwa'],
            'Geita' => ['Geita', 'Bukombe', 'Itilima', 'Nyamagana'],
            'Mbeya' => ['Mbeya', 'Mbarali', 'Mbozi', 'Kyela', 'Tunduma', 'Chunya'],
            'Mwanza' => ['Nyamagana', 'Ilemela', 'Ukerewe', 'Geita', 'Misungwi', 'Kwimba'],
            'Morogoro' => ['Morogoro', 'Kilosa', 'Ifakara', 'Kilombero', 'Ulanga', 'Gairo'],
            'Kilimanjaro' => ['Moshi', 'Rombo', 'Same', 'Mwanga', 'Siha'],
            'Tanga' => ['Tanga', 'Korogwe', 'Muheza', 'Handeni', 'Lushoto', 'Pangani'],
            'Iringa' => ['Iringa', 'Mufindi', 'Kilolo', 'Njombe', 'Makete'],
            'Tabora' => ['Tabora', 'Nzega', 'Uyui', 'Sikonge', 'Igunga'],
            'Shinyanga' => ['Shinyanga', 'Kahama', 'Kishapu', 'Msalala', 'Ushetu'],
            'Kigoma' => ['Kigoma', 'Kasulu', 'Kibondo', 'Uvinza', 'Buhigwe'],
            'Singida' => ['Singida', 'Manyoni', 'Ikungi', 'Iramba', 'Mkalama'],
            'Rukwa' => ['Sumbawanga', 'Nkasi', 'Kalambo', 'Kwela'],
            'Songwe' => ['Songwe', 'Mbozi', 'Ileje', 'Chileta'],
            'Kagera' => ['Bukoba', 'Biharamulo', 'Karagwe', 'Muleba', 'Kyerwa'],
            'Lindi' => ['Lindi', 'Nachingwea', 'Liwale', 'Ruangwa', 'Kilwa'],
            'Mtwara' => ['Mtwara', 'Tandahimba', 'Newala', 'Masasi', 'Nanyumbu'],
            'Pwani' => ['Kibaha', 'Bagamoyo', 'Rufiji', 'Mkuranga', 'Kisarawe'],
            'Ruvuma' => ['Songea', 'Tunduru', 'Mbinga', 'Mazamba'],
            'Simiyu' => ['Bariadi', 'Busega', 'Itilima', 'Meatu', 'Maswa'],
            'Njombe' => ['Njombe', 'Wanging\'ombe', 'Ludewa', 'Makambako'],
            'Katavi' => ['Mlele', 'Mpanda', 'Tanganyika'],
            'Manyara' => ['Babati', 'Hanang', 'Kiteto', 'Mbulu', 'Simanjiro'],
            'Mara' => ['Bunda', 'Butiama', 'Musoma', 'Rorya', 'Serengeti', 'Tarime'],
            'Kaskazini Pemba' => ['Micheweni', 'Wete'],
            'Kusini Pemba' => ['Chake Chake', 'Mkoani'],
            'Kaskazini Unguja' => ['Kaskazini A', 'Kaskazini B'],
            'Kusini Unguja' => ['Kati', 'Kusini'],
            'Mjini Magharibi' => ['Magharibi', 'Mjini'],
        ];

        $regionModels = [];
        foreach ($regions as $regionName => $districts) {
            $region = Region::create([
                'name' => $regionName,
                'code' => strtoupper(substr($regionName, 0, 3)),
            ]);
            $regionModels[$regionName] = $region;

            foreach ($districts as $districtName) {
                District::create([
                    'name' => $districtName,
                    'code' => strtoupper(substr($districtName, 0, 5)),
                    'region_id' => $region->id,
                ]);
            }
        }

        // ============ SECTORS ============
        $sectors = [
            'Agriculture', 'Livestock', 'Fishing', 'Business', 'Salaried', 'Student', 'Unemployed', 'Farmer', 'Industry', 'Transport', 'Services',
        ];
        foreach ($sectors as $sectorName) {
            Sector::create(['name' => $sectorName, 'code' => strtoupper(substr($sectorName, 0, 4))]);
        }

        $this->command->info('✓ Regions, districts and sectors seeded.');
    }
}
