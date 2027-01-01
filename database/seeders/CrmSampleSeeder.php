<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\CrmContact;
use App\Models\CrmTask;
use App\Models\Institution;
use App\Models\Lead;
use App\Models\LeadStage;
use App\Models\LoanProduct;
use App\Models\OfficerTarget;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Database\Seeder;

/** Invented leads, tasks and talks for the sample institution. On a live system only as DatabaseSeeder allows, and only where there are none. */
class CrmSampleSeeder extends Seeder
{
    private const LEADS = [
        ['Rehema', 'Safari', 600000, 0, 'Web', 0, 0], ['Juma', 'Ally', 1200000, 0, 'Call', 0, 1], ['Zawadi', 'Mushi', 450000, 0, 'Web', 0, 0], ['Neema', 'Paul', 800000, 1, 'Agent', 0, 2], ['Baraka', 'John', 2000000, 1, 'Visit', 1, 0], ['Hassan', 'Omar', 2500000, 2, 'Visit', 1, 1],
        ['Grace', 'Lema', 900000, 2, 'Office', 1, 3], ['Peter', 'Kessy', 3500000, 3, 'Agent', 2, 0], ['Anna', 'Shayo', 700000, 'Applied', 'Web', 1, null], ['Musa', 'Iddi', 1500000, 'Applied', 'Office', 2, null], ['Joyce', 'Mbwana', 500000, 'Applied', 'Call', 3, null],
        ['Said', 'Bakari', 1000000, 'Applied', 'Visit', 4, null], ['Lucy', 'Massawe', 400000, 'Lost', 'Web', 2, null], ['Emmanuel', 'Joseph', 5000000, 'Lost', 'Call', 3, null], ['Halima', 'Rashid', 650000, 'Lost', 'Web', 5, null], ['David', 'Mollel', 800000, 'Applied', 'Agent', 5, null],
    ];

    public function run(): void
    {
        $institution = Institution::where('code', 'KDL')->first();
        if (DatabaseSeeder::password() === null || ! $institution || Lead::withoutGlobalScopes()->where('institution_id', $institution->id)->exists()) {
            return;
        }
        Tenant::set($institution->id);
        $stages = LeadStage::of($institution->id);
        $staff = User::where('institution_id', $institution->id)->where('is_active', true)->get()->filter(fn (User $user) => $user->can('crm.use'))->values();
        $products = LoanProduct::pluck('id');
        foreach (self::LEADS as $number => [$first, $last, $amount, $at, $source, $monthsAgo, $callIn]) {
            $isOpen = is_int($at);
            $lead = new Lead(['institution_id' => $institution->id, 'first_name' => $first, 'last_name' => $last, 'phone' => '07000000'.str_pad((string) $number, 2, '0', STR_PAD_LEFT), 'amount' => $amount, 'tenor' => 6, 'source' => $source, 'product_id' => $products[$number % $products->count()], 'assigned_to' => $staff[$number % $staff->count()]->id,
                'status' => $isOpen ? ($at === 0 ? 'New' : 'Talking') : $at, 'lead_stage_id' => $isOpen ? $stages[$at]->id : null, 'follow_up_on' => $callIn === null ? null : today()->addDays($callIn), 'lost_reason' => $at === 'Lost' ? 'Went to another lender' : null]);
            $lead->created_at = now()->startOfMonth()->subMonths($monthsAgo)->addDays($monthsAgo ? $number : 0);
            $lead->save();
        }

        $clients = Client::orderBy('id')->limit(12)->get();
        foreach ([['Call', 'Ask about the guarantor', 0, '10:00'], ['Visit', 'See the shop', 0, '14:30'], ['Call', 'Papers are missing', -1, null], ['Meeting', 'Meet the Umoja team', 2, '09:00'], ['Call', 'Ask if they need a new loan', 4, null]] as $number => [$kind, $title, $days, $time]) {
            foreach ($staff as $place => $user) {
                CrmTask::create(['institution_id' => $institution->id, 'client_id' => $clients[($number + $place * 5) % $clients->count()]->id, 'kind' => $kind, 'title' => $title, 'due_on' => today()->addDays($days), 'due_at' => $time, 'assigned_to' => $user->id, 'created_by' => $user->id]);
            }
        }
        foreach (range(0, 27) as $number) {
            CrmContact::create(['institution_id' => $institution->id, 'client_id' => $clients[$number % $clients->count()]->id, 'kind' => ['Call', 'Visit', 'Message'][$number % 3], 'note' => ['Business goes well.', 'Will bring the papers this week.', 'Asked about a larger loan.', 'Did not answer, try again.'][$number % 4], 'happened_at' => now()->subDays($number * $number / 5 + 1), 'created_by' => $staff[$number % $staff->count()]->id]);
        }
        foreach ($staff as $user) {
            OfficerTarget::create(['institution_id' => $institution->id, 'user_id' => $user->id, 'month' => today()->startOfMonth(), 'clients' => 8, 'loans' => 4, 'lent' => 8000000, 'collected' => 4000000]);
        }
        Tenant::clear();
    }
}
