<h3>{{ $family['name'] ?? $contact['parentName'] ?? 'Family' }}</h3>
<p>
    {{ $a['status'] === 'needs_parent_review' ? 'Pending leadership approval' : ucfirst($a['status']) }}
    · <strong>{{ $payment }}</strong>
    @if ($invoice)
        · ${{ number_format($invoice->amount_cents / 100, 2) }}
        @if ($invoice->paid_at)
            · {{ substr($invoice->paid_at, 0, 10) }}
        @endif
    @endif
</p>
<p class="quiet">Applied {{ substr($a['created_at'], 0, 10) }} · {{ !empty($family['preapproved']) ? 'Preapproved' : 'Not preapproved' }}</p>
@if (!empty($family['email']))
    <a style="text-decoration:underline" href="mailto:{{ $family['email'] }}">{{ $family['email'] }}</a>
@endif
<dl class="grid" style="margin:16px 0">
    @foreach ([
        'Primary' => ['parentName', 'phone'],
        'Mother' => ['motherName', 'motherPhone'],
        'Father' => ['fatherName', 'fatherPhone'],
        'Spouse' => ['spouseName', 'spousePhone'],
        'Emergency' => ['emergencyContact', 'emergencyPhone'],
        'Pickup' => ['pickupPerson', 'pickupPhone'],
    ] as $role => [$nameKey, $phoneKey])
        @php
            $name = $contact[$nameKey] ?? '';
            $phone = $contact[$phoneKey] ?? '';
        @endphp
        @if ($name || $phone)
            <div>
                <dt class="quiet">{{ $role }}</dt>
                <dd>{{ $name }}
                    @if ($phone)
                        <a style="display:block;text-decoration:underline" href="tel:{{ preg_replace('/[^+0-9]/', '', $phone) }}">{{ $phone }}</a>
                    @endif
                </dd>
            </div>
        @endif
    @endforeach
</dl>
@php($address = collect(['address', 'city', 'state', 'zip'])->map(fn ($key) => $contact[$key] ?? null)->filter()->implode(', '))
@if ($address)
    <p><strong>Address</strong> {{ $address }}</p>
@endif
@if (!empty($a['data']['guardianSignature']))
    <p class="quiet">Signed by {{ $a['data']['guardianSignature'] }}</p>
@endif
