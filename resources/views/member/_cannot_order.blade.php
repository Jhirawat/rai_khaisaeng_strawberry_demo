@php
    $phones = collect([1, 2, 3])->map(fn ($n) => [
        'name' => (string) \App\Models\Setting::getValue("company_phone_{$n}_name", ''),
        'phone' => (string) \App\Models\Setting::getValue("company_phone_{$n}", ''),
    ])->filter(fn ($contact) => $contact['phone'] !== '');
    $links = collect(['LINE' => 'social_line_url', 'Facebook' => 'social_facebook_url'])
        ->map(fn ($key) => (string) \App\Models\Setting::getValue($key, ''))->filter(fn ($url) => preg_match('#^https?://#', $url));
@endphp
<div class="cannot-order" role="alert">
    <h3 class="fs-5 fw-bold">{{__('Online ordering is not available for this cart yet')}}</h3>
    <p>{{__('Fresh produce must be paid by transfer first, and the farm has not opened online payment yet. Please contact the farm to order. Your cart is still saved.')}}</p>
    @if($phones->isNotEmpty() || $links->isNotEmpty())
    <ul class="list-unstyled mb-0">
        @foreach($phones as $contact)<li><a href="tel:{{preg_replace('/[^0-9+]/', '', $contact['phone'])}}">{{trim($contact['name'].' '.$contact['phone'])}}</a></li>@endforeach
        @foreach($links as $label => $url)<li><a href="{{$url}}" target="_blank" rel="noopener">{{$label}}</a></li>@endforeach
    </ul>
    @endif
</div>
<style>.cannot-order{border:2px solid var(--brand);border-radius:12px;padding:1rem;color:var(--text)}.cannot-order a{display:inline-flex;align-items:center;min-height:44px;font-weight:700}</style>
