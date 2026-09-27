<?php

namespace Database\Seeders;

use App\Models\BotBank;
use Illuminate\Database\Seeder;

class BotMsp2Seeder extends Seeder
{
    // BOT-licensed banks & financial institutions operating in Tanzania
    // (used by MSP2_07 deposits/borrowings and MSP2_08 agent-banking balances).
    private array $banks = [
        'NMB Bank Plc',
        'CRDB Bank Plc',
        'NBC Bank Limited',
        'TPB Bank Plc',
        'Stanbic Bank Tanzania Limited',
        'Standard Chartered Bank (Tanzania) Limited',
        'Absa Bank Tanzania Limited',
        'Bank of Africa Tanzania Limited',
        'Citibank Tanzania Limited',
        'Diamond Trust Bank (T) Limited',
        'EXIM Bank (T) Limited',
        'KCB Bank Tanzania Limited',
        'Mkombozi Commercial Bank Plc',
        'Mwalimu Commercial Bank Plc',
        'Azania Bank Limited',
        'Bank of Baroda (Tanzania) Limited',
        'Tanzania Development Bank',
        'Amana Bank Limited',
        'Kilimanjaro Co-operative Bank',
        'CITI Bank (via) National Microfinance Bank',
    ];

    public function run(): void
    {
        foreach ($this->banks as $i => $name) {
            BotBank::updateOrCreate(
                ['name' => $name],
                ['code' => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 3)), 'sort_order' => $i, 'is_active' => true]
            );
        }

        $this->command->info('✓ BOT banks seeded.');
    }
}