@php
    $finder = \App\Services\DuplicateTeacherFinder::class;
    $fields = [
        'employee_id' => 'Employee ID',
        'email' => 'Login email',
        'department' => 'Department',
        'status' => 'Profile status',
        'employment_status' => 'Employment status',
        'activated' => 'Activated',
        'date_of_birth' => 'Date of birth',
        'personal_phone' => 'Personal phone',
        'created_at' => 'Created',
    ];
@endphp

<style>
    .erp-cmp-verdict { padding: .75rem 1rem; border-radius: .5rem; font-size: .875rem; margin-bottom: 1rem; }
    .erp-cmp-verdict.is-dup { background: rgb(254 242 242); color: rgb(153 27 27); }
    .erp-cmp-verdict.is-not { background: rgb(243 244 246); color: rgb(55 65 81); }
    .dark .erp-cmp-verdict.is-dup { background: rgb(127 29 29 / .3); color: rgb(254 202 202); }
    .dark .erp-cmp-verdict.is-not { background: rgb(55 65 81 / .4); color: rgb(209 213 219); }
    .erp-cmp-badges { display: flex; flex-wrap: wrap; gap: .375rem; margin-top: .5rem; }
    .erp-cmp-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
    .erp-cmp-table th, .erp-cmp-table td { padding: .5rem .625rem; border-bottom: 1px solid rgb(229 231 235); text-align: left; vertical-align: top; }
    .erp-cmp-table th { font-weight: 600; white-space: nowrap; width: 11rem; color: rgb(107 114 128); }
    .erp-cmp-table thead th { color: inherit; width: auto; }
    .erp-cmp-role { display: block; font-size: .75rem; font-weight: 400; color: rgb(107 114 128); }
    .erp-cmp-same { background: rgb(254 249 195 / .6); }
    .dark .erp-cmp-same { background: rgb(113 63 18 / .35); }
    .dark .erp-cmp-table th, .dark .erp-cmp-table td { border-color: rgb(55 65 81); }
    .erp-cmp-scroll { overflow-x: auto; }
</style>

@if ($matches !== [])
    <div class="erp-cmp-verdict is-dup">
        <strong>Likely the same person.</strong> Duplicate Profiles already groups these two profiles:
        <div class="erp-cmp-badges">
            @foreach ($matches as $match)
                <x-filament::badge :color="$match['strength'] === $finder::STRONG ? 'danger' : ($match['strength'] === $finder::LIKELY ? 'warning' : 'gray')" size="sm">
                    {{ $match['label'] }}: {{ $match['value'] }}
                </x-filament::badge>
            @endforeach
        </div>
    </div>
@elseif (! $hasProfile)
    <div class="erp-cmp-verdict is-not">
        The address belongs to an account with no teacher profile, such as a staff or admin account.
    </div>
@else
    <div class="erp-cmp-verdict is-not">
        These two profiles share nothing else that Duplicate Profiles checks (employee ID, name, date of birth,
        secondary email, personal phone). Compare the details below before deciding.
    </div>
@endif

<div class="erp-cmp-scroll">
    <table class="erp-cmp-table">
        <thead>
            <tr>
                <th></th>
                @foreach ($profiles as $profile)
                    <th>
                        <span class="erp-cmp-role">{{ $profile['role'] }}</span>
                        @if ($profile['url'])
                            <x-filament::link :href="$profile['url']" target="_blank" icon="heroicon-m-arrow-top-right-on-square" icon-position="after">
                                {{ $profile['name'] ?: '—' }}
                            </x-filament::link>
                        @else
                            {{ $profile['name'] ?: '—' }}
                        @endif
                    </th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($fields as $field => $label)
                @php
                    $values = array_column($profiles, $field);
                    $same = $field !== 'activated' && count($values) === 2 && filled($values[0]) && $values[0] === $values[1];
                @endphp
                <tr @class(['erp-cmp-same' => $same])>
                    <th>{{ $label }}</th>
                    @foreach ($profiles as $profile)
                        <td>
                            @switch($field)
                                @case('status')
                                    @if ($profile['status'])
                                        <x-filament::badge :color="$finder::STATUSES[$profile['status']][1]" size="sm">
                                            {{ $finder::STATUSES[$profile['status']][0] }}
                                        </x-filament::badge>
                                    @else
                                        —
                                    @endif
                                    @break
                                @case('employment_status')
                                    @if ($profile['employment_status'])
                                        <x-filament::badge :color="$profile['employment_color']" size="sm">{{ $profile['employment_status'] }}</x-filament::badge>
                                    @else
                                        —
                                    @endif
                                    @break
                                @case('activated')
                                    <x-filament::badge :color="$profile['activated'] ? 'success' : 'gray'" size="sm">
                                        {{ $profile['activated'] ? 'Yes' : 'No' }}
                                    </x-filament::badge>
                                    @break
                                @default
                                    {{ $profile[$field] ?: '—' }}
                            @endswitch
                        </td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<p style="font-size: .75rem; color: rgb(107 114 128); margin-top: .5rem;">Highlighted rows hold the same value in both profiles.</p>
