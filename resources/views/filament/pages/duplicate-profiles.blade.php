<x-filament-panels::page>
    @php
        $finder = \App\Services\DuplicateTeacherFinder::class;
        $counts = $this->groupCounts();
        $groups = $this->filteredGroups();
        $shown = array_slice($groups, 0, $this->limit);
        $colour = fn (string $strength): string => match ($strength) {
            $finder::STRONG => 'danger',
            $finder::LIKELY => 'warning',
            default => 'gray',
        };
    @endphp

    <style>
        .dup-toolbar { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; }
        .dup-toolbar > .dup-search { flex: 1 1 16rem; }
        .dup-toolbar > .dup-select { flex: 0 1 14rem; }
        .dup-list { display: flex; flex-direction: column; gap: .75rem; }
        .dup-heading { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; }
        .dup-matches { display: flex; flex-wrap: wrap; gap: .375rem; margin-bottom: .75rem; }
        .dup-match-value { font-size: .8125rem; color: rgb(107 114 128); }
        .dup-table { width: 100%; border-collapse: collapse; font-size: .875rem; }
        .dup-table th { text-align: left; font-weight: 600; padding: .5rem .625rem; border-bottom: 1px solid rgb(229 231 235); white-space: nowrap; }
        .dup-table td { padding: .5rem .625rem; border-bottom: 1px solid rgb(243 244 246); vertical-align: top; }
        .dup-table tr:last-child td { border-bottom: 0; }
        .dup-muted { color: rgb(107 114 128); font-size: .75rem; }
        .dup-scroll { overflow-x: auto; }
        .dup-more { display: flex; justify-content: center; }
        .dark .dup-table th { border-color: rgb(55 65 81); }
        .dark .dup-table td { border-color: rgb(31 41 55); }
        .dark .dup-match-value, .dark .dup-muted { color: rgb(156 163 175); }
    </style>

    <div class="dup-list">
        <x-filament::section icon="heroicon-o-information-circle">
            <x-slot name="heading">Profiles that may be the same person</x-slot>

            <div class="dup-muted" style="font-size: .875rem;">
                <p>
                    Profiles that share something a person has only one of are put in one group. Open a group to see
                    its profiles side by side, then open a profile to decide which to keep. Nothing here changes data.
                </p>
                <p style="margin-top: .5rem;">
                    <strong>Strong:</strong> same employee ID, or same name and date of birth.
                    <strong>Likely:</strong> same secondary email, personal phone, or email username on different addresses.
                    <strong>Possible:</strong> same name only. Two different people can share a name.
                </p>
                <p style="margin-top: .5rem;">
                    Groups found: Strong <strong>{{ $counts['strong'] ?? 0 }}</strong>
                    &middot; Likely <strong>{{ $counts['likely'] ?? 0 }}</strong>
                    &middot; Possible <strong>{{ $counts['possible'] ?? 0 }}</strong>
                </p>
            </div>
        </x-filament::section>

        <div class="dup-toolbar">
            <div class="dup-search">
                <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                    <x-filament::input type="search" placeholder="Search name, employee ID, email, phone…"
                        wire:model.live.debounce.400ms="search" />
                </x-filament::input.wrapper>
            </div>
            <div class="dup-select">
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="strength">
                        <option value="">All strengths</option>
                        @foreach ($finder::STRENGTHS as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            <div class="dup-select">
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="reason">
                        <option value="">Any match</option>
                        @foreach ($finder::REASONS as $value => [$label])
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            <div class="dup-select">
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="profileStatus">
                        <option value="">Any profile status</option>
                        @foreach ($this->profileStatusOptions() as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            <div class="dup-select">
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="employmentStatus">
                        <option value="">Any employment status</option>
                        @foreach ($this->employmentStatusOptions() as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            <span class="dup-muted">{{ count($groups) }} {{ \Illuminate\Support\Str::plural('group', count($groups)) }}</span>
        </div>

        @forelse ($shown as $group)
            <x-filament::section collapsible collapsed compact wire:key="dup-{{ $group['key'] }}">
                <x-slot name="heading">
                    <span class="dup-heading">
                        <x-filament::badge :color="$colour($group['strength'])">
                            {{ $finder::STRENGTHS[$group['strength']] }}
                        </x-filament::badge>
                        <span>{{ implode(' / ', array_unique(array_column($group['members'], 'name'))) }}</span>
                    </span>
                </x-slot>
                <x-slot name="description">
                    {{ count($group['members']) }} profiles
                    ({{ implode(' + ', array_map(fn ($s) => $finder::STATUSES[$s][0], array_unique(array_column($group['members'], 'status')))) }})
                    &middot; {{ implode(', ', array_column($group['matches'], 'label')) }}
                </x-slot>

                <div class="dup-matches">
                    @foreach ($group['matches'] as $match)
                        <x-filament::badge :color="$colour($match['strength'])" size="sm">
                            {{ $match['label'] }}: <span class="dup-match-value">{{ $match['value'] }}</span>
                        </x-filament::badge>
                    @endforeach
                    <span style="margin-left: auto;">{{ ($this->mergeAction)(['group' => $group['key']]) }}</span>
                </div>

                <div class="dup-scroll">
                    <table class="dup-table">
                        <thead>
                            <tr>
                                <th>Teacher</th>
                                <th>Employee ID</th>
                                <th>Login email</th>
                                <th>Department</th>
                                <th>Profile status</th>
                                <th>Employment status</th>
                                <th>Activated</th>
                                <th>Score</th>
                                <th>Created</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($group['members'] as $member)
                                <tr wire:key="dup-{{ $group['key'] }}-{{ $member['id'] }}">
                                    <td>{{ $member['name'] }}</td>
                                    <td>{{ $member['employee_id'] ?: '—' }}</td>
                                    <td>{{ $member['email'] ?: 'No account' }}</td>
                                    <td>{{ $member['department'] ?: '—' }}</td>
                                    <td>
                                        <x-filament::badge :color="$finder::STATUSES[$member['status']][1]" size="sm">
                                            {{ $finder::STATUSES[$member['status']][0] }}
                                        </x-filament::badge>
                                    </td>
                                    <td>
                                        @if ($member['employment_status'])
                                            <x-filament::badge :color="$member['employment_color']" size="sm">
                                                {{ $member['employment_status'] }}
                                            </x-filament::badge>
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td>
                                        <x-filament::badge :color="$member['activated'] ? 'success' : 'gray'" size="sm">
                                            {{ $member['activated'] ? 'Yes' : 'No' }}
                                        </x-filament::badge>
                                    </td>
                                    <td>{{ $member['profile_score'] ?? '—' }}</td>
                                    <td>{{ $member['created_at'] ?? '—' }}</td>
                                    <td>
                                        <x-filament::link :href="$this->profileUrl($member['id'])" target="_blank" icon="heroicon-m-arrow-top-right-on-square" size="sm">
                                            Open
                                        </x-filament::link>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-filament::section>
        @empty
            <x-filament::section>
                <div class="dup-muted" style="text-align: center; font-size: .875rem;">
                    No duplicate profiles match this search or filter.
                </div>
            </x-filament::section>
        @endforelse

        @if (count($groups) > count($shown))
            <div class="dup-more">
                <x-filament::button color="gray" wire:click="showMore">
                    Show more ({{ count($groups) - count($shown) }} left)
                </x-filament::button>
            </div>
        @endif
    </div>
</x-filament-panels::page>
