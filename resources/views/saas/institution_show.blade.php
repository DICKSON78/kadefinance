@extends('layouts.app')

@section('title', $institution->name)

@section('content')
<div class="space-y-6">
    <x-page-head icon="ph-bank" icon-tone="gold" :title="$institution->name" :subtitle="$institution->code . ' · ' . ($institution->email ?? 'no email')" :back="true" back-url="{{ route('saas.institutions') }}"/>
    <x-hero :title="$institution->name" icon="ph-bank" over="Institution" :status="$institution->is_active ? 'Active' : 'Inactive'" :tone="$institution->is_active ? 'green' : 'gray'" :facts="[['ph-hash', $institution->code], ['ph-phone', $institution->phone], ['ph-envelope-simple', $institution->email]]" />

    <div class="grid grid-cols-2 md:grid-cols-5 gap-4">
        <x-stat-card icon="ph-users-three" tone="blue" label="Clients" :value="number_format($institution->client_count)" hint2="Registered by them" />
        <x-stat-card icon="ph-money-wavy" tone="brand" label="Loans" :value="number_format($institution->loan_count)" hint2="Since the start" />
        <x-stat-card icon="ph-chart-pie-slice" tone="red" label="Outstanding" :value="'TZS ' . number_format($institution->outstanding)" hint2="Owed by their borrowers" />
        <x-stat-card icon="ph-user-gear" tone="purple" label="Users" :value="number_format($institution->user_count)" hint2="Who can sign in" />
        <x-stat-card icon="ph-check-circle" tone="green" label="Status" :value="$institution->is_active ? 'Active' : 'Inactive'" hint2="Of this institution" />
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="space-y-6">
            @if($asked = json_decode((string) ($gateway['mail_asked'] ?? ''), true))
                <div class="notice notice-info !mb-0"><span class="flex-1"><strong>{{ $asked['by'] }} asks to connect {{ $asked['address'] }}</strong>{{ $asked['provider'] ? ', kept by '.$asked['provider'] : '' }}. Phone {{ $asked['phone'] }}.</span>
                    <form method="POST" action="{{ route('saas.context.set') }}">@csrf<input type="hidden" name="institution_id" value="{{ $institution->id }}"><input type="hidden" name="to" value="mail"><button type="submit" class="kade-btn kade-btn-primary kade-btn-sm"><i class="ph ph-plugs-connected"></i> Connect it</button></form></div>
            @endif
            <x-data-card title="Subscription" :subtitle="'Current plan and payment history'">
                @if($subscription)
                    <div class="p-4 space-y-2 text-sm">
                        <div class="flex justify-between"><span class="text-gray-500">Plan</span><span class="font-semibold">{{ $subscription->plan?->name ?? '-' }} ({{ $subscription->plan?->code ?? '-' }})</span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Status</span>
                            <span class="badge {{ $subscription->status === 'Active' ? 'bg-green-100 text-green-800' : ($subscription->status === 'Trial' ? 'bg-blue-100 text-blue-800' : 'bg-red-100 text-red-800') }}">{{ $subscription->status }}</span>
                        </div>
                        <div class="flex justify-between"><span class="text-gray-500">Started</span><span>{{ $subscription->start_date?->format('d M Y') }}</span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Trial ends</span><span>{{ $subscription->trial_ends_at?->format('d M Y') ?? '-' }}</span></div>
                        <div class="flex justify-between"><span class="text-gray-500">Price / mo</span><span>TZS {{ number_format($subscription->price_per_month) }}</span></div>
                    </div>
                @else
                    <x-empty icon="ph-receipt" title="No subscription" subtitle="This institution has no subscription record." />
                @endif
                @if($subscriptions->count())
                    <div class="border-t border-gray-200">
                        <table class="kade-table">
                            <thead>
                                <tr><th>Plan</th><th>Status</th><th>Started</th><th>Price</th></tr>
                            </thead>
                            <tbody>
                                @foreach($subscriptions as $s)
                                    <tr>
                                        <td>{{ $s->plan?->name ?? '-' }}</td>
                                        <td><span class="badge badge-blue">{{ $s->status }}</span></td>
                                        <td>{{ $s->start_date?->format('d M Y') }}</td>
                                        <td>TZS {{ number_format($s->price_per_month) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-data-card>

            <x-data-card title="Billing invoices" :count="$invoices->count()">
                @if($invoices->count())
                    <table class="kade-table">
                        <thead>
                            <tr><th>Invoice</th><th>Period</th><th>Amount</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                            @foreach($invoices as $invoice)
                                <tr>
                                    <td class="font-medium">{{ $invoice->invoice_no }}</td>
                                    <td>{{ $invoice->billing_period }}</td>
                                    <td>TZS {{ number_format($invoice->amount) }}</td>
                                    <td><span class="badge {{ $invoice->status === 'Paid' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">{{ $invoice->status }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <x-empty icon="ph-invoice" title="No invoices" subtitle="No billing invoices have been generated." />
                @endif
            </x-data-card>

            <x-data-card title="Installed apps" :count="$apps->count()">
                @if($apps->count())
                    <div class="p-4 flex flex-wrap gap-2">
                        @foreach($apps as $app)
                            <span class="badge bg-[#4E5186] text-white">{{ strtoupper($app->app_key) }} @if($app->installed !== false)<i class="ph ph-check ml-1"></i>@endif</span>
                        @endforeach
                    </div>
                @else
                    <p class="p-4 text-sm text-gray-500">No custom app registrations.</p>
                @endif
            </x-data-card>

            <x-data-card title="Recent notifications" :count="$notifications->count()">
                @if($notifications->count())
                    <table class="kade-table">
                        <thead>
                            <tr><th>Channel</th><th>Recipient</th><th>Subject</th><th>Status</th><th>Sent</th></tr>
                        </thead>
                        <tbody>
                            @foreach($notifications as $notification)
                                <tr>
                                    <td><span class="badge badge-blue">{{ $notification->channel }}</span></td>
                                    <td>{{ $notification->recipient }}</td>
                                    <td class="max-w-xs truncate">{{ $notification->subject }}</td>
                                    <td><span class="badge {{ $notification->status === 'Sent' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}">{{ $notification->status }}</span></td>
                                    <td>{{ optional($notification->sent_at)->format('d M Y H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <x-empty icon="ph-bell" title="No notifications" subtitle="Nothing sent to this institution yet." />
                @endif
            </x-data-card>
        </div>

        <div class="space-y-6">
            <x-data-card title="Mobile payments (Clickpesa)" subtitle="USSD-PUSH collections across this institution" :count="$payments->count()">
                @if($payments->count())
                    <table class="kade-table">
                        <thead>
                            <tr><th>Ref</th><th>Loan</th><th>Amount</th><th>Status</th><th>Paid</th></tr>
                        </thead>
                        <tbody>
                            @foreach($payments as $payment)
                                <tr>
                                    <td class="font-mono text-xs">{{ $payment->order_reference }}</td>
                                    <td>{{ $payment->loan_no ?? $payment->invoice_no ?? '-' }}</td>
                                    <td>TZS {{ number_format($payment->amount) }}</td>
                                    <td><span class="badge {{ match($payment->status) { 'Success' => 'bg-green-100 text-green-800', 'Failed' => 'bg-red-100 text-red-800', default => 'bg-blue-100 text-blue-800' } }}">{{ $payment->status }}</span></td>
                                    <td>{{ optional($payment->paid_at)->format('d M Y H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <x-empty icon="ph-device-mobile" title="No mobile payments" subtitle="No Clickpesa transactions yet for this institution." />
                @endif
            </x-data-card>

            <x-data-card title="Gateway settings" subtitle="The institution's own Clickpesa account, where its clients' repayments go" bodyClass="p-0">
                <form action="{{ route('saas.institution.gateway', $institution) }}" method="POST" class="p-4 space-y-4">
                    @csrf
                    <div class="flex items-center justify-between">
                        <label class="form-label mb-0">Enabled</label>
                        <label class="inline-flex items-center gap-2 cursor-pointer">
                            <input type="checkbox" name="clickpesa_enabled" value="1" class="form-checkbox" {{ ($gateway['clickpesa_enabled'] ?? '0') === '1' ? 'checked' : '' }}>
                            <span class="text-sm text-gray-600">Accept mobile money repayments</span>
                        </label>
                    </div>
                    <div>
                        <label class="form-label">Client ID</label>
                        <x-form.input type="text" name="clickpesa_client_id" value="{{ $gateway['clickpesa_client_id'] ?? '' }}" />
                    </div>
                    <div>
                        <label class="form-label">API Key</label>
                        <x-form.input type="password" name="clickpesa_api_key" autocomplete="new-password" placeholder="{{ filled($gateway['clickpesa_api_key'] ?? null) ? 'Saved, leave blank to keep' : '' }}" />
                    </div>
                    <div>
                        <label class="form-label">Webhook Secret</label>
                        <x-form.input type="password" name="clickpesa_webhook_secret" autocomplete="new-password" placeholder="{{ filled($gateway['clickpesa_webhook_secret'] ?? null) ? 'Saved, leave blank to keep' : 'Optional shared secret for webhook calls' }}" />
                    </div>
                    <div class="flex justify-end">
                        <button type="submit" class="kade-btn kade-btn-primary"><i class="ph ph-floppy-disk"></i> Save Gateway Settings</button>
                    </div>
                </form>
            </x-data-card>
        </div>
    </div>
</div>
@endsection