<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section icon="heroicon-o-information-circle">
            <x-slot name="heading">Login emails compared with the ERP</x-slot>

            <div class="space-y-2 text-sm">
                <p>
                    Each teacher is matched to the ERP by employee ID, and their login email (users table) is shown
                    beside the email HR holds. Using the ERP email where they differ should cut down bounced mail.
                </p>
                <p class="text-gray-500 dark:text-gray-400">
                    Nothing changes until you press a button, and then only the login email in the users table.
                    The profile's secondary email is left alone.
                </p>
                <p class="text-gray-500 dark:text-gray-400">
                    The list holds still while you work: a row you update or merge stays in place, marked, until you
                    press <strong>Reload list</strong> (compares again, no ERP call) or <strong>Refresh from ERP</strong>
                    (fetches the ERP again, then compares). Updating an email never calls the ERP.
                </p>

                @php($counts = $this->counts())
                <p>
                    @if($at = $this->fetchedAt())
                        <strong>ERP fetched:</strong> {{ $at }}
                        &middot; <strong>List built:</strong> {{ $this->builtAt() ?? '—' }}
                        &middot; Different: <strong>{{ $counts['different'] ?? 0 }}</strong>
                        &middot; Same: {{ $counts['same'] ?? 0 }}
                        &middot; No email in ERP: {{ $counts['no_erp_email'] ?? 0 }}
                        &middot; Not found in ERP: {{ $counts['not_in_erp'] ?? 0 }}
                    @else
                        <strong>Not fetched yet.</strong> Press "Refresh from ERP" to start.
                    @endif
                </p>
            </div>
        </x-filament::section>

        {{ $this->table }}
    </div>
</x-filament-panels::page>
