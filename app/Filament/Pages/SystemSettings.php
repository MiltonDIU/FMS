<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Support\Icons\Heroicon;

class SystemSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected string $view = 'filament.pages.system-settings';

    protected static ?string $slug = 'settings';

    protected static ?string $title = 'System Settings';

    public static function canAccess(): bool
    {
        return auth()->user()->can('View:SystemSettings', Setting::class);
    }

    /**
     * Themes the site can actually be switched to.
     *
     * Delegates to App\Helpers\Theme so the dropdown, the frontend and the
     * font settings all agree on what "installed" means. It used to accept any
     * folder carrying a layout, which let a half-finished theme be selected and
     * then fail at render time; the helper requires every view the site needs.
     */
    public static function getAvailableThemes(): array
    {
        return \App\Helpers\Theme::options();
    }

    public ?array $data = [];

    public ?array $preview_overview = null;

    public ?array $preview_raw_payload = null;

    public bool $preview_exists_locally = false;

    public ?string $preview_teacher_name = null;

    public ?int $preview_teacher_id = null;

    public function mount(): void
    {
        $settings = Setting::all()->pluck('value', 'key')->toArray();

        // Convert boolean strings
        foreach ($settings as $key => $value) {
            $setting = Setting::where('key', $key)->first();
            if ($setting && $setting->type === 'boolean') {
                $settings[$key] = filter_var($value, FILTER_VALIDATE_BOOLEAN);
            }
        }

        // Explicitly cast custom boolean settings
        $boolKeys = ['export_overwrite', 'import_dry_run', 'import_skip_existing', \App\Models\Teacher::HIDE_UNVERIFIED_SETTING, \App\Helpers\MaintenanceMode::ENABLED_KEY, \App\Helpers\MaintenanceMode::ALLOW_ADMINS_KEY, \App\Helpers\AdminNotice::ENABLED_KEY, \App\Helpers\GoogleAnalytics::ENABLED_KEY, \App\Helpers\GoogleAnalytics::SKIP_SIGNED_IN_KEY, \App\Helpers\SearchEngines::BLOCKED_KEY, 'allow_teacher_erp_sync', \App\Models\Feedback::ENABLED_SETTING, \App\Models\Feedback::EMAIL_UPDATES_SETTING];
        foreach (array_keys(static::getAvailableThemes()) as $slug) {
            $boolKeys[] = \App\Helpers\FontManager::settingKey($slug, 'footer_match_theme');
        }
        foreach ($boolKeys as $bk) {
            if (isset($settings[$bk])) {
                $settings[$bk] = filter_var($settings[$bk], FILTER_VALIDATE_BOOLEAN);
            }
        }

        // Decode the JSON-encoded branding social links into an array for the repeater.
        if (isset($settings['branding_social_links'])) {
            $decoded = json_decode($settings['branding_social_links'], true);
            $settings['branding_social_links'] = is_array($decoded) ? $decoded : [];
        } else {
            $settings['branding_social_links'] = [];
        }

        // Show the auto-generated (palette) value in each override field so
        // the admin can see the color currently in use. An empty stored
        // override means "use the palette", so we surface the generated value
        // as the visible input while keeping the underlying state null.
        foreach (\App\Helpers\ColorPalette::OVERRIDE_KEYS as $key) {
            if (empty($settings[$key])) {
                $settings[$key] = \App\Helpers\ColorPalette::defaultValueFor($key);
            }
        }
        foreach (\App\Helpers\ColorPalette::SURFACE_KEYS as $key) {
            if (empty($settings[$key])) {
                $settings[$key] = \App\Helpers\ColorPalette::SURFACE_META[$key]['default'] ?? null;
            }
        }

        $settings['global_custom_fonts'] = \App\Helpers\FontManager::customFonts();

        $mode = 'preset';
        if (isset($settings['theme_color_mode'])) {
            $mode = $settings['theme_color_mode'];
        } elseif (! empty($settings['diu_primary_color'])) {
            $mode = 'custom';
        }

        $this->form->fill(array_merge([
            'profile_mandatory_weight' => 80,
            'profile_optional_weight' => 20,
            'profile_enable_relative_benchmark' => false,
            'profile_benchmark_base_percent' => 30,
            'profile_pub_benchmark_multiplier' => 7,
            'profile_award_benchmark_multiplier' => 2,
            'profile_training_benchmark_multiplier' => 2,
            'profile_pub_tier1_count' => 3,
            'profile_pub_tier2_count' => 5,
            'profile_pub_tier3_count' => 10,
            'profile_award_tier1_count' => 1,
            'profile_award_tier2_count' => 2,
            'profile_award_tier3_count' => 3,
            'profile_training_tier1_count' => 1,
            'profile_training_tier2_count' => 2,
            'profile_training_tier3_count' => 3,
            'profile_min_skills' => 3,
            'profile_min_teaching_areas' => 2,
            'profile_min_social_links' => 2,
            'weight_basic' => 8,
            'weight_contact' => 8,
            'weight_personal' => 6,
            'weight_academic_info' => 5,
            'weight_education' => 18,
            'weight_publication' => 15,
            'weight_experience' => 12,
            'weight_training' => 7,
            'weight_award' => 5,
            'weight_skill' => 6,
            'weight_teaching' => 5,
            'weight_membership' => 3,
            'weight_social' => 2,
            'export_limit' => 0,
            'export_provider' => 'auto',
            'export_overwrite' => false,
            'import_limit' => 0,
            'import_dry_run' => false,
            'import_skip_existing' => true,
            'teacher_login_mode' => 'individual',
            \App\Models\Teacher::HIDE_UNVERIFIED_SETTING => false,
            \App\Models\Feedback::ENABLED_SETTING => true,
            \App\Models\Feedback::EMAIL_UPDATES_SETTING => true,
            \App\Helpers\MaintenanceMode::ENABLED_KEY => false,
            \App\Helpers\MaintenanceMode::ALLOW_ADMINS_KEY => true,
            \App\Helpers\AdminNotice::ENABLED_KEY => false,
            \App\Helpers\AdminNotice::STYLE_KEY => \App\Helpers\AdminNotice::DEFAULT_STYLE,
            \App\Helpers\GoogleAnalytics::ENABLED_KEY => false,
            \App\Helpers\GoogleAnalytics::SKIP_SIGNED_IN_KEY => true,
            \App\Helpers\SearchEngines::BLOCKED_KEY => false,
            'teacher_integration_api_url' => 'http://localhost:8000/api/v1/teachers/preview',
            'teacher_integration_mapping' => 'erp_teacher_profile',
            'hr_api_base_url' => '',
            'hr_api_token_url' => 'https://auth0.diu.edu.bd/realms/diu/protocol/openid-connect/token',
            'hr_api_search_path' => \App\Services\HrApiService::DEFAULT_SEARCH_PATH,
            'hr_api_profile_path' => \App\Services\HrApiService::DEFAULT_PROFILE_PATH,
            'hr_api_client_id' => '',
            'hr_api_client_secret' => '',
            'hr_api_username' => '',
            'hr_api_password' => '',
            'import_approve_active_teachers' => true,
            'import_rank_sort_order' => true,
            'active_theme' => \App\Helpers\Theme::active(),
            'diu_color_palette' => 'diu',
            'diu_primary_color' => null,
            'global_custom_fonts' => [],
            'theme_color_mode' => $mode,
            'appearance_mode' => 'light',
        ] + array_fill_keys(\App\Helpers\ColorPalette::OVERRIDE_KEYS, null) + array_fill_keys(\App\Helpers\ColorPalette::SURFACE_KEYS, null), $settings));
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Tabs::make('Settings')
                    ->vertical()
                    ->tabs([
                        Tab::make('Maintenance Mode')
                            ->icon('heroicon-o-wrench-screwdriver')
                            ->badge(fn (): ?string => match (true) {
                                \App\Helpers\MaintenanceMode::enabled() => 'ON',
                                \App\Helpers\AdminNotice::active() => 'NOTICE',
                                default => null,
                            })
                            ->badgeColor(fn (): string => \App\Helpers\MaintenanceMode::enabled() ? 'danger' : 'warning')
                            ->schema([
                                Section::make('Internal Notice')
                                    ->description('A message across the top of every admin panel page, for everyone signed in. The public site keeps working as usual — use this for work that does not need it taken down.')
                                    ->schema([
                                        Toggle::make(\App\Helpers\AdminNotice::ENABLED_KEY)
                                            ->label('Show the notice to signed-in users')
                                            ->default(false)
                                            ->live()
                                            ->onColor('warning')
                                            ->helperText('Takes effect as soon as you press Save Settings.'),

                                        \Filament\Forms\Components\Textarea::make(\App\Helpers\AdminNotice::MESSAGE_KEY)
                                            ->label('Notice')
                                            ->placeholder('e.g. Profile editing will be paused on Friday from 6 PM to 8 PM for a system update.')
                                            ->rows(3)
                                            ->maxLength(1000)
                                            ->required(fn (Get $get): bool => (bool) $get(\App\Helpers\AdminNotice::ENABLED_KEY)),

                                        Select::make(\App\Helpers\AdminNotice::STYLE_KEY)
                                            ->label('Colour')
                                            ->options(collect(\App\Helpers\AdminNotice::STYLES)->map(fn (array $s): string => $s['label'])->all())
                                            ->default(\App\Helpers\AdminNotice::DEFAULT_STYLE)
                                            ->selectablePlaceholder(false),
                                    ]),

                                Section::make('Site Maintenance')
                                    ->description('While on, every public page — including unknown URLs and error pages — shows only the maintenance message below, with a 503 status so search engines keep the site indexed. The admin panel keeps working so you can do the internal work and switch it back off.')
                                    ->schema([
                                        Toggle::make(\App\Helpers\MaintenanceMode::ENABLED_KEY)
                                            ->label('Put the site in maintenance mode')
                                            ->default(false)
                                            ->live()
                                            ->onColor('danger')
                                            ->helperText('Takes effect as soon as you press Save Settings.'),

                                        Toggle::make(\App\Helpers\MaintenanceMode::ALLOW_ADMINS_KEY)
                                            ->label('Let signed-in admins see the site normally')
                                            ->default(true)
                                            ->helperText('On: anyone signed in with access to System Settings browses the public site as usual, to check the work. Off: they see the maintenance page too.'),

                                        TextInput::make(\App\Helpers\MaintenanceMode::TITLE_KEY)
                                            ->label('Heading')
                                            ->placeholder(\App\Helpers\MaintenanceMode::DEFAULT_TITLE)
                                            ->maxLength(120)
                                            ->helperText('Leave empty to use the default.'),

                                        \Filament\Forms\Components\Textarea::make(\App\Helpers\MaintenanceMode::MESSAGE_KEY)
                                            ->label('Message')
                                            ->placeholder(\App\Helpers\MaintenanceMode::DEFAULT_MESSAGE)
                                            ->rows(3)
                                            ->maxLength(1000)
                                            ->helperText('Leave empty to use the default. Also returned to the mobile apps by the API.'),

                                        \Filament\Forms\Components\FileUpload::make(\App\Helpers\MaintenanceMode::BACKGROUND_KEY)
                                            ->label('Background Image')
                                            ->disk('public')
                                            ->directory('maintenance')
                                            ->image()
                                            ->imageEditor()
                                            ->maxSize(5120)
                                            ->helperText('Optional. Fills the whole page behind a dark overlay so the text stays readable. A wide landscape photo (1920×1080 or larger, JPG/WebP) works best. Remove it to go back to the plain page.'),
                                    ]),
                            ]),
                        Tab::make('Teacher API Integration')
                            ->icon('heroicon-o-cloud-arrow-down')
                            ->schema([
                                Section::make('HR API (DIU SSO)')
                                    ->description('Credentials for the live HR employee API. Leave the base URL empty to keep using the legacy database only. Save first, then press Test Connection.')
                                    ->columns(2)
                                    ->schema([
                                        TextInput::make('hr_api_base_url')
                                            ->label('Base URL')
                                            ->placeholder('https://api.diu.edu.bd')
                                            ->helperText('Host only. The two endpoint paths below are appended to it.')
                                            ->columnSpanFull(),

                                        TextInput::make('hr_api_token_url')
                                            ->label('Token URL')
                                            ->placeholder('https://auth0.diu.edu.bd/realms/diu/protocol/openid-connect/token')
                                            ->helperText('Full address, not appended to the base URL — the token service is a different host.')
                                            ->columnSpanFull(),

                                        /*
                                         * The two paths are here so a vendor
                                         * moving an endpoint is a field to edit
                                         * rather than a file to change and a
                                         * deployment to wait for.
                                         */
                                        TextInput::make('hr_api_search_path')
                                            ->label('Employee Search Path')
                                            ->placeholder(\App\Services\HrApiService::DEFAULT_SEARCH_PATH)
                                            ->helperText('Appended to the base URL. Used when searching the ERP for a teacher to import. Leave empty to use ' . \App\Services\HrApiService::DEFAULT_SEARCH_PATH)
                                            ->columnSpanFull(),

                                        TextInput::make('hr_api_profile_path')
                                            ->label('Employee Profile Path')
                                            ->placeholder(\App\Services\HrApiService::DEFAULT_PROFILE_PATH)
                                            ->helperText('Appended to the base URL. Used by "Fill Fields from ERP" and by the profile merge on the edit screen. Put ' . \App\Services\HrApiService::EMPLOYEE_ID_PLACEHOLDER . ' where the employee id belongs; without it the id is added at the end. Leave empty to use ' . \App\Services\HrApiService::DEFAULT_PROFILE_PATH)
                                            ->columnSpanFull(),

                                        TextInput::make('hr_api_client_id')
                                            ->label('Client ID'),

                                        TextInput::make('hr_api_client_secret')
                                            ->label('Client Secret')
                                            ->password()
                                            ->revealable(),

                                        TextInput::make('hr_api_username')
                                            ->label('Username'),

                                        TextInput::make('hr_api_password')
                                            ->label('Password')
                                            ->password()
                                            ->revealable(),

                                        \Filament\Schemas\Components\Actions::make([
                                            Action::make('testHrApi')
                                                ->label('Test Connection')
                                                ->icon('heroicon-o-signal')
                                                ->color('warning')
                                                ->action('testHrApiConnection'),
                                        ])->columnSpanFull(),
                                    ]),

                                Section::make('On Import')
                                    ->description('Defaults applied to the Create Teacher form when a profile is pulled in. Nothing is saved until you review the form and press Create.')
                                    ->schema([
                                        Toggle::make('import_approve_active_teachers')
                                            ->label('Approve and publish employed teachers')
                                            ->default(true)
                                            ->helperText('When the HR system reports a status the employment_statuses table treats as employed, the form opens with Profile Status set to Approved, Publicly Visible on, and the account active. Login follows that status\'s own "allow login" setting.'),

                                        Toggle::make('import_rank_sort_order')
                                            ->label('Position by designation rank')
                                            ->default(true)
                                            ->helperText('Places the teacher at the end of their designation\'s block within their department, rather than at the very end of the whole list.'),
                                    ]),

                                Section::make('Field Mapping')
                                    ->description('Which set of rules converts an incoming payload into teacher records. This applies to both sources — the HR API and the legacy database.')
                                    ->columns(2)
                                    ->schema([
                                        Select::make('teacher_integration_mapping')
                                            ->label('Mapping Rule')
                                            ->options(fn () => \App\Models\IntegrationMapping::pluck('name', 'slug')->toArray())
                                            ->default('erp_teacher_profile')
                                            ->required()
                                            ->live()
                                            ->helperText('Change a field name, or add one, on the Integration Mappings screen — no code change needed.'),

                                        Placeholder::make('mapping_summary')
                                            ->label('Rules in this mapping')
                                            ->content(function (Get $get): string {
                                                $mapping = \App\Models\IntegrationMapping::where('slug', $get('teacher_integration_mapping'))->first();

                                                if (! $mapping) {
                                                    return 'No mapping selected.';
                                                }

                                                $rules = $mapping->mapping_config ?? [];

                                                // How many of the rules describe repeated sections
                                                // (educations, publications…) rather than plain columns.
                                                $relations = collect($rules)
                                                    ->pluck('target_model')
                                                    ->filter(fn ($model) => $model && ! in_array($model, ['User', 'Teacher'], true))
                                                    ->unique()
                                                    ->values();

                                                return count($rules) . ' field rules'
                                                    . ($relations->isNotEmpty()
                                                        ? ', covering ' . $relations->implode(', ')
                                                        : '');
                                            }),

                                        \Filament\Schemas\Components\Actions::make([
                                            Action::make('viewMappings')
                                                ->label('View / Edit Field Mappings')
                                                ->icon('heroicon-o-arrow-top-right-on-square')
                                                ->color('gray')
                                                ->url(fn () => \App\Filament\Resources\IntegrationMappings\IntegrationMappingResource::getUrl('index'))
                                                ->openUrlInNewTab(),
                                        ])->columnSpanFull(),
                                    ]),

                                Section::make('Legacy Import Fallback')
                                    ->description('Used only when the HR API is not configured or a search result came from the legacy database.')
                                    ->collapsed()
                                    ->schema([
                                        TextInput::make('teacher_integration_api_url')
                                            ->label('Preview Endpoint URL')
                                            ->placeholder('http://localhost:8000/api/v1/teachers/preview')
                                            ->default('http://localhost:8000/api/v1/teachers/preview')
                                            ->columnSpanFull(),
                                    ]),
                            ]),
                        Tab::make('Teacher Settings')
                            ->icon('heroicon-o-academic-cap')
                            ->schema([
                                Section::make('Account Creation')
                                    ->description('Settings for new teacher account creation')
                                    ->schema([
                                        TextInput::make('teacher_default_password')
                                            ->label('Default Password')
                                            ->password()
                                            ->revealable()
                                            ->helperText('Password for newly created teacher accounts'),
                                        Toggle::make('teacher_send_welcome_email')
                                            ->label('Send Welcome Email')
                                            ->helperText('Automatically send login credentials to new teachers'),
                                    ]),
                                Section::make('Teacher Login Control')
                                    ->description('Configure login access modes for teachers')
                                    ->schema([
                                        \Filament\Forms\Components\Select::make('teacher_login_mode')
                                            ->label('Teacher Login Mode')
                                            ->options([
                                                'individual' => 'Individual Settings Only',
                                                'allow_all' => 'Allow All Active Teachers (Override)',
                                                'disable_all' => 'Disable All Teacher Logins',
                                            ])
                                            ->default('individual')
                                            ->required(),
                                    ]),
                                Section::make('Teacher ERP Synchronization')
                                    ->description('Allow faculty members to compare their profile with the DIU ERP system and import data')
                                    ->schema([
                                        Toggle::make('allow_teacher_erp_sync')
                                            ->label('Allow Teachers to Sync with ERP')
                                            ->helperText('When enabled, teachers will see a "Compare with ERP" option on their My Profile page. They can compare FMS data with ERP and selectively merge or override sections. When disabled, this option is hidden from teachers.')
                                            ->default(false),
                                    ]),
                                Section::make('Feedback')
                                    ->description('Let users report problems and suggest features from the panel. Answers are given from the Feedback Inbox.')
                                    ->schema([
                                        Toggle::make(\App\Models\Feedback::ENABLED_SETTING)
                                            ->label('Show the Feedback menu')
                                            ->default(true)
                                            ->helperText('On: everybody signed in sees a Feedback menu to send problems and ideas and follow the answers. Off: the menu is hidden and nothing new can be sent. The Feedback Inbox and everything already in it stay available to the team.'),
                                        Toggle::make(\App\Models\Feedback::EMAIL_UPDATES_SETTING)
                                            ->label('Email the user when the team answers')
                                            ->default(true)
                                            ->helperText('A panel notification is always sent. With this on, an email goes out too — including the "done, please check" message. Internal notes are never sent.'),
                                    ]),
                                Section::make('Public Profile Visibility')
                                    ->description('Which teacher profiles the public website, its search, its counts, the sitemap and the API show')
                                    ->schema([
                                        Toggle::make(\App\Models\Teacher::HIDE_UNVERIFIED_SETTING)
                                            ->label('Hide unverified profiles from the public')
                                            ->default(false)
                                            ->helperText('On: a teacher whose verification status is Unverified is not shown publicly, even when active and not archived. Off: only the usual rules apply — active and not archived.'),
                                    ]),
                            ]),
                        Tab::make('Profile Integrity & Thresholds')
                            ->icon('heroicon-o-shield-check')
                            ->schema([
                                Section::make('Scoring Weights')
                                    ->description('Configure percentage weights allocated to Mandatory vs Optional profile fields')
                                    ->columns(2)
                                    ->schema([
                                        TextInput::make('profile_mandatory_weight')
                                            ->label('Mandatory Fields Weight (%)')
                                            ->numeric()
                                            ->default(80)
                                            ->minValue(50)
                                            ->maxValue(100)
                                            ->suffix('%')
                                            ->required()
                                            ->helperText('Weight allocated to essential fields (e.g. Employee ID, Phone, Education)'),
                                        TextInput::make('profile_optional_weight')
                                            ->label('Optional Fields Weight (%)')
                                            ->numeric()
                                            ->default(20)
                                            ->minValue(0)
                                            ->maxValue(50)
                                            ->suffix('%')
                                            ->required()
                                            ->helperText('Weight allocated to enrichment fields (e.g. Photo, Bio, Social Links)'),
                                    ]),

                                 Section::make('Relative Peer Benchmark (Dynamic Scoring)')
                                     ->description('Enable dynamic peer-benchmarked evaluation based on top performing faculty members')
                                     ->schema([
                                         Toggle::make('profile_enable_relative_benchmark')
                                             ->label('Enable Relative Peer Benchmark')
                                             ->default(false)
                                             ->reactive()
                                             ->helperText('When enabled, scores for Publications, Awards, and Training Experience scale dynamically against the highest performing faculty member in the system.'),
                                         Grid::make(4)
                                             ->schema([
                                                 TextInput::make('profile_benchmark_base_percent')
                                                     ->label('Base Floor Score (%)')
                                                     ->numeric()
                                                     ->default(30)
                                                     ->minValue(0)
                                                     ->maxValue(100)
                                                     ->suffix('%')
                                                     ->required()
                                                     ->helperText('Percentage of the section score awarded automatically when at least 1 record is entered.'),
                                                 TextInput::make('profile_pub_benchmark_multiplier')
                                                     ->label('Publications Multiplier')
                                                     ->numeric()
                                                     ->default(7)
                                                     ->minValue(1)
                                                     ->required()
                                                     ->helperText('Benchmark target multiplier for Publications (e.g. Multiplier * Designation Level).'),
                                                 TextInput::make('profile_award_benchmark_multiplier')
                                                     ->label('Awards Multiplier')
                                                     ->numeric()
                                                     ->default(2)
                                                     ->minValue(1)
                                                     ->required()
                                                     ->helperText('Benchmark target multiplier for Awards & Honors.'),
                                                 TextInput::make('profile_training_benchmark_multiplier')
                                                     ->label('Training Multiplier')
                                                     ->numeric()
                                                     ->default(2)
                                                     ->minValue(1)
                                                     ->required()
                                                     ->helperText('Benchmark target multiplier for Training Experience.'),
                                             ])
                                             ->visible(fn (callable $get) => (bool) $get('profile_enable_relative_benchmark')),
                                     ]),

                                Section::make('Publications Tiered Scoring (Absolute Mode)')
                                    ->description('Configure entry count milestones for 50%, 80%, and 100% publication credit (used when Relative Benchmark is OFF)')
                                    ->columns(3)
                                    ->schema([
                                        TextInput::make('profile_pub_tier1_count')
                                            ->label('Tier 1 Threshold (50% Credit)')
                                            ->numeric()
                                            ->default(3)
                                            ->minValue(1)
                                            ->required()
                                            ->helperText('Number of publications for 50% credit'),
                                        TextInput::make('profile_pub_tier2_count')
                                            ->label('Tier 2 Threshold (80% Credit)')
                                            ->numeric()
                                            ->default(5)
                                            ->minValue(1)
                                            ->required()
                                            ->helperText('Number of publications for 80% credit'),
                                        TextInput::make('profile_pub_tier3_count')
                                            ->label('Tier 3 Threshold (100% Credit)')
                                            ->numeric()
                                            ->default(10)
                                            ->minValue(1)
                                            ->required()
                                            ->helperText('Number of publications for 100% credit'),
                                    ]),

                                Section::make('Awards & Honors Tiered Scoring')
                                    ->description('Configure entry count milestones for 50%, 80%, and 100% awards credit')
                                    ->columns(3)
                                    ->schema([
                                        TextInput::make('profile_award_tier1_count')
                                            ->label('Tier 1 Threshold (50% Credit)')
                                            ->numeric()
                                            ->default(1)
                                            ->minValue(1)
                                            ->required(),
                                        TextInput::make('profile_award_tier2_count')
                                            ->label('Tier 2 Threshold (80% Credit)')
                                            ->numeric()
                                            ->default(2)
                                            ->minValue(1)
                                            ->required(),
                                        TextInput::make('profile_award_tier3_count')
                                            ->label('Tier 3 Threshold (100% Credit)')
                                            ->numeric()
                                            ->default(3)
                                            ->minValue(1)
                                            ->required(),
                                    ]),

                                Section::make('Training Experience Tiered Scoring')
                                    ->description('Configure entry count milestones for 50%, 80%, and 100% training credit')
                                    ->columns(3)
                                    ->schema([
                                        TextInput::make('profile_training_tier1_count')
                                            ->label('Tier 1 Threshold (50% Credit)')
                                            ->numeric()
                                            ->default(1)
                                            ->minValue(1)
                                            ->required(),
                                        TextInput::make('profile_training_tier2_count')
                                            ->label('Tier 2 Threshold (80% Credit)')
                                            ->numeric()
                                            ->default(2)
                                            ->minValue(1)
                                            ->required(),
                                        TextInput::make('profile_training_tier3_count')
                                            ->label('Tier 3 Threshold (100% Credit)')
                                            ->numeric()
                                            ->default(3)
                                            ->minValue(1)
                                            ->required(),
                                    ]),

                                Section::make('Standard Section Thresholds')
                                    ->description('Specify minimum entry counts required for 100% section credit in standard fields')
                                    ->columns(3)
                                    ->schema([
                                        TextInput::make('profile_min_skills')
                                            ->label('Minimum Skills Count')
                                            ->numeric()
                                            ->default(3)
                                            ->minValue(1)
                                            ->required()
                                            ->helperText('Number of skills required for 100% skills credit'),
                                        TextInput::make('profile_min_teaching_areas')
                                            ->label('Minimum Teaching Areas Count')
                                            ->numeric()
                                            ->default(2)
                                            ->minValue(1)
                                            ->required()
                                            ->helperText('Number of teaching areas / courses required for 100% credit'),
                                        TextInput::make('profile_min_social_links')
                                            ->label('Minimum Social / Academic Links Count')
                                            ->numeric()
                                            ->default(2)
                                            ->minValue(1)
                                            ->required()
                                            ->helperText('Number of links (e.g. Google Scholar, LinkedIn) required for 100% credit'),
                                    ]),

                                Section::make('Section Score Weights (13 Profile Tabs)')
                                    ->description('Customize percentage weights allocated to each profile section (Default sum = 100%). System automatically normalizes the total ratio.')
                                    ->collapsible()
                                    ->collapsed()
                                    ->columns(3)
                                    ->schema([
                                        TextInput::make('weight_basic')
                                            ->label('Basic Info Weight')
                                            ->numeric()
                                            ->default(8)
                                            ->suffix('%')
                                            ->required(),
                                        TextInput::make('weight_contact')
                                            ->label('Contact Info Weight')
                                            ->numeric()
                                            ->default(8)
                                            ->suffix('%')
                                            ->required(),
                                        TextInput::make('weight_personal')
                                            ->label('Personal Details Weight')
                                            ->numeric()
                                            ->default(6)
                                            ->suffix('%')
                                            ->required(),
                                        TextInput::make('weight_academic_info')
                                            ->label('Academic Info (Research) Weight')
                                            ->numeric()
                                            ->default(5)
                                            ->suffix('%')
                                            ->required(),
                                        TextInput::make('weight_education')
                                            ->label('Academic Qualification Weight')
                                            ->numeric()
                                            ->default(18)
                                            ->suffix('%')
                                            ->required(),
                                        TextInput::make('weight_publication')
                                            ->label('Publications Weight')
                                            ->numeric()
                                            ->default(15)
                                            ->suffix('%')
                                            ->required(),
                                        TextInput::make('weight_experience')
                                            ->label('Job Experience Weight')
                                            ->numeric()
                                            ->default(12)
                                            ->suffix('%')
                                            ->required(),
                                        TextInput::make('weight_training')
                                            ->label('Training Experience Weight')
                                            ->numeric()
                                            ->default(7)
                                            ->suffix('%')
                                            ->required(),
                                        TextInput::make('weight_award')
                                            ->label('Awards & Honors Weight')
                                            ->numeric()
                                            ->default(5)
                                            ->suffix('%')
                                            ->required(),
                                        TextInput::make('weight_skill')
                                            ->label('Skills & Expertise Weight')
                                            ->numeric()
                                            ->default(6)
                                            ->suffix('%')
                                            ->required(),
                                        TextInput::make('weight_teaching')
                                            ->label('Teaching Areas Weight')
                                            ->numeric()
                                            ->default(5)
                                            ->suffix('%')
                                            ->required(),
                                        TextInput::make('weight_membership')
                                            ->label('Memberships Weight')
                                            ->numeric()
                                            ->default(3)
                                            ->suffix('%')
                                            ->required(),
                                        TextInput::make('weight_social')
                                            ->label('Social Links Weight')
                                            ->numeric()
                                            ->default(2)
                                            ->suffix('%')
                                            ->required(),
                                    ]),
                            ]),
                        Tab::make('Dashboard Settings')
                            ->icon('heroicon-o-squares-2x2')
                            ->schema([
                                Section::make('Performance')
                                    ->schema([
                                        Toggle::make('check_package_updates')
                                            ->label('Check for Package Updates')
                                            ->helperText('Enabling this may slow down the dashboard load time as it checks for latest versions.'),
                                    ]),
                            ]),
                        Tab::make('Mail Configuration')
                            ->icon('heroicon-o-envelope')
                            ->schema([
                                Section::make('SMTP Settings')
                                    ->description('Configure your email server settings')
                                    ->schema([
                                        \Filament\Forms\Components\Select::make('mail_mailer')
                                            ->label('Mailer')
                                            ->options([
                                                'smtp' => 'SMTP',
                                                'log' => 'Log (Local Debugging)',
                                            ])
                                            ->default('smtp')
                                            ->required(),
                                        TextInput::make('mail_host')
                                            ->label('Host')
                                            ->default('smtp.gmail.com')
                                            ->required(),
                                        TextInput::make('mail_port')
                                            ->label('Port')
                                            ->numeric()
                                            ->default(587)
                                            ->required(),
                                        TextInput::make('mail_username')
                                            ->label('Username')
                                            ->required(),
                                        TextInput::make('mail_password')
                                            ->label('Password')
                                            ->password()
                                            ->revealable(),
                                        TextInput::make('mail_encryption')
                                            ->label('Encryption')
                                            ->default('tls'),
                                    ])->columns(2),
                                Section::make('Sender Identity')
                                    ->schema([
                                        TextInput::make('mail_from_address')
                                            ->label('From Address')
                                            ->email()
                                            ->required(),
                                        TextInput::make('mail_from_name')
                                            ->label('From Name')
                                            ->default(config('app.name')),
                                    ])->columns(2),
                            ]),
                        Tab::make('Frontend Settings')
                            ->icon('heroicon-o-globe-alt')
                            // A reminder that will be wanted on launch day.
                            ->badge(fn (): ?string => \App\Helpers\SearchEngines::blocked() ? 'NOINDEX' : null)
                            ->badgeColor('warning')
                            ->schema([
                                Section::make('Search Engines')
                                    ->description('For while the site runs on a demo or staging address. Every page is sent with "noindex, nofollow", so Google and other search engines leave it out of their results; pages already listed drop out the next time they are crawled. Turn it off when the site moves to its real address.')
                                    ->schema([
                                        Toggle::make(\App\Helpers\SearchEngines::BLOCKED_KEY)
                                            ->label('Hide this site from search engines')
                                            ->default(false)
                                            ->onColor('warning')
                                            ->helperText('robots.txt is left as it is on purpose: a page a crawler is not allowed to fetch can still be listed, because the crawler never reads the noindex.'),
                                    ]),

                                Section::make('Google Analytics')
                                    ->description('Adds Google Analytics (GA4) to every public page, whichever theme is active. The admin panel and the maintenance page are never tracked.')
                                    ->schema([
                                        Toggle::make(\App\Helpers\GoogleAnalytics::ENABLED_KEY)
                                            ->label('Enable Google Analytics')
                                            ->default(false)
                                            ->live(),

                                        TextInput::make(\App\Helpers\GoogleAnalytics::ID_KEY)
                                            ->label('Measurement ID')
                                            ->placeholder('G-XXXXXXXXXX')
                                            ->helperText('From Google Analytics → Admin → Data streams → your web stream.')
                                            ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? strtoupper(trim($state)) : null)
                                            ->regex('/^\s*[gG]-[A-Za-z0-9]{4,16}\s*$/')
                                            ->validationMessages(['regex' => 'A GA4 measurement ID looks like G-XXXXXXXXXX.'])
                                            ->required(fn (Get $get): bool => (bool) $get(\App\Helpers\GoogleAnalytics::ENABLED_KEY)),

                                        Toggle::make(\App\Helpers\GoogleAnalytics::SKIP_SIGNED_IN_KEY)
                                            ->label("Don't count signed-in users")
                                            ->default(true)
                                            ->helperText('On: visits from anyone signed in — the team, and teachers looking at their own profiles — are not sent to Google, so the numbers are public visitors only.'),
                                    ]),


                                \Filament\Schemas\Components\Section::make('Global Custom Font Library')
                                    ->description('Add any Google Fonts family by name, upload your own font file, or point at an externally hosted one. Everything added here becomes selectable in the per-theme font dropdowns below.')
                                    ->collapsed()
                                    ->schema([
                                        \Filament\Forms\Components\Repeater::make('global_custom_fonts')
                                            ->label('Font Library')
                                            ->schema([
                                                \Filament\Forms\Components\Hidden::make('id'),
                                                \Filament\Forms\Components\Hidden::make('format'),
                                                \Filament\Forms\Components\Hidden::make('weight'),
                                                \Filament\Forms\Components\Select::make('source')
                                                    ->label('Source')
                                                    ->options([
                                                        'google' => 'Google Fonts (by name)',
                                                        'upload' => 'Uploaded file',
                                                        'url' => 'External URL',
                                                    ])
                                                    ->default('google')
                                                    ->required()
                                                    ->live()
                                                    ->helperText('Google Fonts needs no URL — just the family name.'),
                                                \Filament\Forms\Components\TextInput::make('name')
                                                    ->label('Label')
                                                    ->required()
                                                    ->placeholder('Lora')
                                                    ->helperText('Shown in the font dropdowns.'),
                                                \Filament\Forms\Components\TextInput::make('family')
                                                    ->label('CSS font-family Name')
                                                    ->placeholder('Lora')
                                                    ->required(fn (\Filament\Schemas\Components\Utilities\Get $get): bool => in_array($get('source'), ['google', 'url'], true))
                                                    ->helperText('Exactly as Google spells it, e.g. "Noto Serif Bengali".'),
                                                \Filament\Forms\Components\TextInput::make('weights')
                                                    ->label('Weights')
                                                    ->placeholder(\App\Helpers\FontManager::FALLBACK_WEIGHTS)
                                                    ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get): bool => $get('source') === 'google')
                                                    ->helperText('Semicolon list like 400;700, or a variable range like 200..800 — but only if the family publishes a variable axis, otherwise the request fails. Blank uses ' . \App\Helpers\FontManager::FALLBACK_WEIGHTS . '.'),
                                                \Filament\Forms\Components\FileUpload::make('file')
                                                    ->label('Upload Font File')
                                                    ->disk('public')
                                                    ->directory('fonts')
                                                    ->acceptedFileTypes(['font/woff2', 'font/woff', 'font/ttf', 'font/otf', 'font/sfnt', 'application/font-woff', 'application/font-woff2', 'application/x-font-ttf', 'application/vnd.ms-opentype'])
                                                    ->maxSize(5120)
                                                    ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get): bool => $get('source') === 'upload')
                                                    ->helperText('A .woff2 / .ttf / .otf / .sfnt file. Use .ttf if this font also needs to appear in PDF exports.'),
                                                \Filament\Forms\Components\TextInput::make('url')
                                                    ->label('External Font URL')
                                                    ->url()
                                                    ->placeholder('https://example.com/font.woff2')
                                                    ->visible(fn (\Filament\Schemas\Components\Utilities\Get $get): bool => $get('source') === 'url')
                                                    ->helperText('A font file, or a stylesheet that declares the family.'),
                                            ])
                                            ->columns(4)
                                            ->default([])
                                            ->createItemButtonLabel('Add Font')
                                    ]),

                                ...self::fontSections(),

                                \Filament\Schemas\Components\Section::make('Theme and Color Customization')
                                    ->description('Select the active design theme and configure the portal color system. Changing the color mode or custom base color will instantly update the default values below in real-time before saving.')
                                    ->collapsed()
                                    ->columns(3)
                                    ->schema(array_merge([
                                        \Filament\Forms\Components\Select::make('active_theme')
                                            ->label('Active Theme')
                                            ->options(fn () => static::getAvailableThemes())
                                            ->default(fn () => \App\Helpers\Theme::active())
                                            ->helperText('Themes are folders under resources/views/frontend/themes. Drop one in and it appears here; delete one and the site falls back to another rather than breaking.')
                                            ->live()
                                            ->required()
                                            ->columnSpanFull(),
                                        // Reads the dropdown rather than holding its own
                                        // state, so the card follows the selection
                                        // immediately and never gets saved.
                                        \Filament\Forms\Components\ViewField::make('active_theme_preview')
                                            ->label('Preview')
                                            ->view('filament.forms.theme-preview')
                                            ->viewData(fn (\Filament\Schemas\Components\Utilities\Get $get) => [
                                                'slug' => $get('active_theme'),
                                            ])
                                            ->dehydrated(false)
                                            ->columnSpanFull(),
                                        \Filament\Forms\Components\Radio::make('theme_color_mode')
                                            ->label('Theme Color Settings Mode')
                                            ->options([
                                                'preset' => 'Preset Color Theme (Select from pre-defined colors)',
                                                'custom' => 'Custom Brand Color (Input your own Hex Code)',
                                            ])
                                            ->default('preset')
                                            ->live()
                                            ->columnSpanFull()
                                            ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                self::updateOverridesLive($state, $set, $get);
                                            }),
                                        \Filament\Forms\Components\Radio::make('appearance_mode')
                                            ->label('Appearance Mode (Light / Dark / System)')
                                            ->options([
                                                'light' => 'Light',
                                                'dark' => 'Dark',
                                                'system' => 'System (follow OS preference)',
                                            ])
                                            ->default('light')
                                            ->live()
                                            ->columnSpanFull()
                                            ->helperText('Controls the portal light/dark appearance. Frontend visitors can override this using the toggle in the header; their choice is remembered locally.'),
                                        \Filament\Forms\Components\Select::make('diu_color_palette')
                                            ->label('Color Palette')
                                            ->options(\App\Helpers\ColorPalette::presetOptions())
                                            ->default('diu')
                                            ->required()
                                            ->live()
                                            ->visible(fn ($get) => $get('theme_color_mode') === 'preset')
                                            ->helperText('Auto-generates the full color scheme from a single base color.')
                                            ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                self::updateOverridesLive($state, $set, $get);
                                            }),
                                        \Filament\Forms\Components\ColorPicker::make('diu_primary_color')
                                            ->label('Custom Primary Color')
                                            ->hex()
                                            ->default(null)
                                            ->requiredIf('theme_color_mode', 'custom')
                                            ->live()
                                            ->visible(fn ($get) => $get('theme_color_mode') === 'custom')
                                            ->helperText('Enter a custom HEX code to generate your theme colors.')
                                            ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                self::updateOverridesLive($state, $set, $get);
                                            }),
                                        \Filament\Schemas\Components\Section::make('Page & Card Surface Colors')
                                            ->description('Manage the page background, card surfaces, and border colors dynamically. Default values match the active theme styling.')
                                            ->columns(2)
                                            ->columnSpanFull()
                                            ->schema(
                                                collect(\App\Helpers\ColorPalette::surfaceFields())
                                                    ->map(function ($f) {
                                                        return \Filament\Forms\Components\ColorPicker::make($f['key'])
                                                            ->label($f['label'])
                                                            ->hex()
                                                            ->default($f['default'])
                                                            ->helperText($f['usage'] . ' (Default: ' . $f['default'] . ')');
                                                    })
                                                    ->all()
                                            ),
                                        \Filament\Schemas\Components\Actions::make([
                                            \Filament\Actions\Action::make('reset_colors')
                                                ->label('Reset Colors to Default')
                                                ->icon('heroicon-o-arrow-path')
                                                ->color('gray')
                                                ->requiresConfirmation()
                                                ->action('resetColors'),
                                        ])->columnSpanFull(),
                                    ], collect(\App\Helpers\ColorPalette::colorFields())
                                        ->map(function ($f) {
                                            $default = \App\Helpers\ColorPalette::defaultValueFor($f['key']);
                                            return \Filament\Forms\Components\ColorPicker::make($f['key'])
                                                ->label($f['label'])
                                                ->hex()
                                                ->default($default)
                                                ->helperText($f['usage'] . ' (Auto default: ' . ($default ?? 'n/a') . ')');
                                        })
                                        ->all())),
                            ]),

                        Tab::make('Profile Downloads')
                            ->icon('heroicon-o-arrow-down-tray')
                            ->schema([
                                \Filament\Schemas\Components\Section::make('Profile Download Options')
                                    ->description('Control whether visitors can download a teacher\'s contact (vCard) and CV (PDF) from public profile pages. When a toggle is off, the button is hidden and the download route is blocked.')
                                    ->columns(2)
                                    ->schema([
                                        \Filament\Forms\Components\Toggle::make('profile_enable_vcard')
                                            ->label('Enable vCard (Save Contact) Download')
                                            ->default(true)
                                            ->helperText('When on, a "Save Contact" button appears on public profiles.'),
                                        \Filament\Forms\Components\Toggle::make('profile_enable_cv')
                                            ->label('Enable CV / PDF Download')
                                            ->default(true)
                                            ->helperText('When on, a "Download CV" button appears on public profiles.'),
                                    ]),

                                \Filament\Schemas\Components\Section::make('CV / PDF Content')
                                    ->description('Choose exactly which sections are included in the downloaded CV / PDF. All sections are enabled by default. Unchecked sections are omitted entirely — e.g. turn off "Basic Info" to hide the name/email/contact header, or "Skills" / "Education" to drop them from the file.')
                                    ->columns(2)
                                    ->schema(
                                        collect(\App\Helpers\CvSections::SECTIONS)
                                            ->map(function ($label, $key) {
                                                return \Filament\Forms\Components\Toggle::make(
                                                    \App\Helpers\CvSections::settingKey($key)
                                                )
                                                    ->label($label)
                                                    ->default(true);
                                            })
                                            ->values()
                                            ->all()
                                    ),

                                \Filament\Schemas\Components\Section::make('CV / PDF Watermark')
                                    ->description('Optionally print a faint watermark across every page of the downloaded CV / PDF (e.g. the institution name). Turn it off to export a clean CV.')
                                    ->columns(2)
                                    ->schema([
                                        \Filament\Forms\Components\Toggle::make(\App\Helpers\CvSections::WATERMARK_ENABLED_KEY)
                                            ->label('Enable Watermark on CV / PDF')
                                            ->default(false)
                                            ->live()
                                            ->helperText('When on, the watermark text is printed (faintly) on every page.'),
                                        \Filament\Forms\Components\TextInput::make(\App\Helpers\CvSections::WATERMARK_TEXT_KEY)
                                            ->label('Watermark Text')
                                            ->default('DIU')
                                            ->maxLength(40)
                                            ->helperText('Defaults to the branding watermark text if left empty.'),
                                    ]),
                            ]),

                        Tab::make('Branding & Site Identity')
                            ->icon('heroicon-o-sparkles')
                            ->schema([
                                Section::make('Branding')
                                    ->description('University name, logo, tagline and badge shown in the header across all themes.')
                                    ->collapsible()
                                    ->collapsed()
                                    ->columns(2)
                                    ->schema([
                                        \Filament\Forms\Components\TextInput::make('branding_site_name')
                                            ->label('Site / University Name')
                                            ->required(),
                                        \Filament\Forms\Components\TextInput::make('branding_site_short_name')
                                            ->label('Wordmark (Short Name)')
                                            ->helperText('e.g. DAFFODIL — shown in the header next to the logo.'),
                                        \Filament\Forms\Components\TextInput::make('branding_short_name')
                                            ->label('Organization Short Name')
                                            ->helperText('e.g. DIU — used as the watermark on profile, publication and contact banners.')
                                            ->required(),
                                        \Filament\Forms\Components\TextInput::make('branding_badge_text')
                                            ->label('Badge Text')
                                            ->helperText('e.g. Directory'),
                                        \Filament\Forms\Components\TextInput::make('branding_tagline')
                                            ->label('Tagline'),
                                        \Filament\Forms\Components\Radio::make('branding_logo_mode')
                                            ->label('Logo Mode')
                                            ->options([
                                                'text' => 'Text Monogram (letter in colored box)',
                                                'image' => 'Uploaded Image Logo',
                                            ])
                                            ->default('text')
                                            ->live()
                                            ->columnSpanFull()
                                            ->helperText('Choose whether the header shows the text monogram or an uploaded logo image.'),
                                        \Filament\Forms\Components\FileUpload::make('branding_logo_image')
                                            ->label('Logo Image')
                                            ->disk('public')
                                            ->directory('branding')
                                            ->image()
                                            ->imageEditor()
                                            ->maxSize(2048)
                                            ->visible(fn ($get) => $get('branding_logo_mode') === 'image')
                                            ->helperText('Recommended: transparent PNG or SVG, square-ish aspect.'),
                                        \Filament\Forms\Components\TextInput::make('branding_monogram')
                                            ->label('Monogram Letter')
                                            ->maxLength(2)
                                            ->visible(fn ($get) => $get('branding_logo_mode') === 'text')
                                            ->helperText('Single letter shown in the logo box (e.g. D).'),
                                    ]),

                                Section::make('Location & Address')
                                    ->description('Campus address shown in the header, footer and contact page.')
                                    ->collapsible()
                                    ->collapsed()
                                    ->columns(1)
                                    ->schema([
                                        \Filament\Forms\Components\TextInput::make('branding_address_header')
                                            ->label('Header Address (micro-bar)'),
                                        \Filament\Forms\Components\TextInput::make('branding_address_footer')
                                            ->label('Footer Address'),
                                        \Filament\Forms\Components\TextInput::make('branding_address_full')
                                            ->label('Full Address (contact fallback)'),
                                    ]),

                                Section::make('Contact & External Links')
                                    ->description('Public contact email, phone and external site links.')
                                    ->collapsible()
                                    ->collapsed()
                                    ->columns(2)
                                    ->schema([
                                        \Filament\Forms\Components\TextInput::make('branding_email')
                                            ->label('Contact Email')
                                            ->email(),
                                        \Filament\Forms\Components\TextInput::make('branding_phone')
                                            ->label('Contact Phone'),
                                        \Filament\Forms\Components\TextInput::make('branding_main_site_url')
                                            ->label('Main Site URL')
                                            ->url(),
                                        \Filament\Forms\Components\TextInput::make('branding_main_site_label')
                                            ->label('Main Site Label'),
                                        \Filament\Forms\Components\TextInput::make('branding_login_label')
                                            ->label('Login Button Label')
                                            ->helperText('The /admin/login link label in the header.'),
                                    ]),

                                Section::make('Header Labels')
                                    ->description('Text used in the header badges and statistics bar.')
                                    ->collapsible()
                                    ->collapsed()
                                    ->columns(2)
                                    ->schema([
                                        \Filament\Forms\Components\TextInput::make('branding_portal_label')
                                            ->label('Portal Badge Label'),
                                        \Filament\Forms\Components\TextInput::make('branding_portal_sublabel')
                                            ->label('Portal Badge Sub-label'),
                                        \Filament\Forms\Components\TextInput::make('branding_scholars_label')
                                            ->label('Scholars Count Label'),
                                        \Filament\Forms\Components\TextInput::make('branding_stat_faculties_label')
                                            ->label('Stat: Faculties Label'),
                                        \Filament\Forms\Components\TextInput::make('branding_stat_departments_label')
                                            ->label('Stat: Departments Label'),
                                        \Filament\Forms\Components\TextInput::make('branding_stat_profiles_label')
                                            ->label('Stat: Profiles Label'),
                                    ]),

                                Section::make('Footer')
                                    ->description('Footer name, descriptor, copyright and accreditation text.')
                                    ->collapsible()
                                    ->collapsed()
                                    ->columns(1)
                                    ->schema([
                                        \Filament\Forms\Components\TextInput::make('branding_footer_name')
                                            ->label('Footer University Name'),
                                        \Filament\Forms\Components\TextInput::make('branding_footer_descriptor')
                                            ->label('Footer Descriptor'),
                                        \Filament\Forms\Components\TextInput::make('branding_footer_copyright')
                                            ->label('Copyright Holder')
                                            ->helperText('Shown after the year, e.g. © 2026 <this>.'),
                                        \Filament\Forms\Components\TextInput::make('branding_footer_accreditation')
                                            ->label('Accreditation Line'),
                                    ]),

                                Section::make('Meta / SEO')
                                    ->description('Default page title suffix and meta description.')
                                    ->collapsible()
                                    ->collapsed()
                                    ->columns(1)
                                    ->schema([
                                        \Filament\Forms\Components\TextInput::make('branding_meta_title_suffix')
                                            ->label('Title Suffix')
                                            ->helperText('Appended to page titles, e.g. " - Faculty Directory".'),
                                        \Filament\Forms\Components\Textarea::make('branding_meta_description')
                                            ->label('Default Meta Description')
                                            ->rows(2),
                                    ]),

                                Section::make('Social Media Links')
                                    ->description('Links shown as icons in the footer. Drag to reorder.')
                                    ->collapsible()
                                    ->collapsed()
                                    ->columns(1)
                                    ->schema([
                                        \Filament\Forms\Components\Repeater::make('branding_social_links')
                                            ->label('Social Links')
                                            ->schema([
                                                \Filament\Forms\Components\Select::make('platform')
                                                    ->label('Platform')
                                                    ->options([
                                                        'facebook' => 'Facebook',
                                                        'linkedin' => 'LinkedIn',
                                                        'instagram' => 'Instagram',
                                                        'youtube' => 'YouTube',
                                                        'twitter' => 'X (Twitter)',
                                                        'github' => 'GitHub',
                                                        'google scholar' => 'Google Scholar',
                                                        'researchgate' => 'ResearchGate',
                                                        'website' => 'Website',
                                                    ])
                                                    ->required()
                                                    ->searchable(),
                                                \Filament\Forms\Components\TextInput::make('url')
                                                    ->label('URL')
                                                    ->url()
                                                    ->required()
                                                    ->placeholder('https://...'),
                                            ])
                                            ->columns(2)
                                            ->default([])
                                            ->collapsible()
                                            ->itemLabel(fn (array $state): ?string => $state['platform'] ?? null)
                                            ->createItemButtonLabel('Add Social Link'),
                                    ]),
                            ]),

                        Tab::make('Data Migration')
                            ->icon('heroicon-o-arrow-path')
                            ->visible(fn() => config('services.show_data_migration_tab'))
                            ->schema([
                                Section::make('Background Data Export')
                                    ->description('Export data from the old database into JSON export files in the background using AI parsing.')
                                    ->poll('5s')
                                    ->schema([
                                        \Filament\Forms\Components\Placeholder::make('export_progress')
                                            ->label('Current Progress')
                                            ->content(function() {
                                                $status = Setting::get('export_progress', 'Idle');
                                                if (str_starts_with($status, 'Running:') && !\Illuminate\Support\Facades\DB::table('jobs')->exists()) {
                                                    $status = 'Idle';
                                                    Setting::set('export_progress', 'Idle');
                                                }
                                                return $status;
                                            }),
                                        TextInput::make('export_limit')
                                            ->label('Export Limit')
                                            ->numeric()
                                            ->default(0)
                                            ->helperText('Limit the number of teachers processed per command (0 = all)'),
                                        \Filament\Forms\Components\Select::make('export_provider')
                                            ->label('AI Provider')
                                            ->options([
                                                'auto' => 'Auto-Detect',
                                                'vertex' => 'Vertex AI (Gemini)',
                                                'gemini' => 'Gemini API',
                                                'openrouter' => 'OpenRouter',
                                                'groq' => 'Groq',
                                                'anthropic' => 'Anthropic',
                                                'deepseek' => 'DeepSeek',
                                                'heuristic' => 'Heuristic (Rule-based / No AI)',
                                            ])
                                            ->default('auto')
                                            ->required(),
                                        Toggle::make('export_overwrite')
                                            ->label('Overwrite Existing Exports')
                                            ->helperText('Re-process and overwrite already parsed files'),
                                        \Filament\Schemas\Components\Actions::make([
                                            Action::make('run_export')
                                                ->label('Start Background Export')
                                                ->action('startBackgroundExport')
                                                ->color('warning')
                                                ->icon('heroicon-o-arrow-up-tray'),
                                        ]),
                                    ]),
                                Section::make('Background Data Import')
                                    ->description('Import parsed JSON data into the FMS database in the background.')
                                    ->poll('5s')
                                    ->schema([
                                        \Filament\Forms\Components\Placeholder::make('import_progress')
                                            ->label('Current Progress')
                                            ->content(function() {
                                                $status = Setting::get('import_progress', 'Idle');
                                                if (str_starts_with($status, 'Running:') && !\Illuminate\Support\Facades\DB::table('jobs')->exists()) {
                                                    $status = 'Idle';
                                                    Setting::set('import_progress', 'Idle');
                                                }
                                                return $status;
                                            }),
                                        TextInput::make('import_limit')
                                            ->label('Import Limit')
                                            ->numeric()
                                            ->default(0)
                                            ->helperText('Limit the number of records processed per command (0 = all)'),
                                        Toggle::make('import_dry_run')
                                            ->label('Dry Run')
                                            ->helperText('Validate and preview records without writing to the database'),
                                        Toggle::make('import_skip_existing')
                                            ->label('Skip Existing')
                                            ->default(true)
                                            ->helperText('Skip records if they are already imported'),
                                        \Filament\Schemas\Components\Actions::make([
                                            Action::make('run_import')
                                                ->label('Start Background Import')
                                                ->action('startBackgroundImport')
                                                ->color('success')
                                                ->icon('heroicon-o-arrow-down-tray'),
                                        ]),
                                    ]),
                            ]),
                    ])->columnSpanFull(),
            ]);
    }

    /**
     * Build per-theme font control sections (font roles + "Install New Font").
     *
     * @return array<int, \Filament\Schemas\Components\Component>
     */
    protected static function fontSections(): array
    {
        $themes = array_keys(static::getAvailableThemes());

        return collect($themes)->map(function ($slug) {
            $label = ucwords(str_replace(['_', '-'], ' ', $slug));

            return \Filament\Schemas\Components\Section::make("Typography & Layout — {$label}")
                ->description('Configure typography settings, sizing, and footer styles for this theme.')
                ->collapsed()
                ->columns(3)
                ->schema([
                    \Filament\Forms\Components\Select::make(\App\Helpers\FontManager::settingKey($slug, 'font_sans'))
                        ->label('Body / Sans Font')
                        ->options(fn () => static::fontOptionsWithCurrent($slug, 'font_sans'))
                        ->default(\App\Helpers\FontManager::DEFAULTS['sans'])
                        ->searchable()
                        ->helperText('Used for body text (font-sans).'),
                    \Filament\Forms\Components\Select::make(\App\Helpers\FontManager::settingKey($slug, 'font_display'))
                        ->label('Display / Heading Font')
                        ->options(fn () => static::fontOptionsWithCurrent($slug, 'font_display'))
                        ->default(\App\Helpers\FontManager::DEFAULTS['display'])
                        ->searchable()
                        ->helperText('Used for headings (font-display).'),
                    \Filament\Forms\Components\Select::make(\App\Helpers\FontManager::settingKey($slug, 'font_mono'))
                        ->label('Mono / Code Font')
                        ->options(fn () => static::fontOptionsWithCurrent($slug, 'font_mono'))
                        ->default(\App\Helpers\FontManager::DEFAULTS['mono'])
                        ->searchable()
                        ->helperText('Used for code/mono text (font-mono).'),
                    \Filament\Forms\Components\Select::make(\App\Helpers\FontManager::settingKey($slug, 'font_bangla'))
                        ->label('Bangla Font')
                        ->options(fn () => static::fontOptionsWithCurrent($slug, 'font_bangla'))
                        ->default(\App\Helpers\FontManager::DEFAULTS['bangla'])
                        ->searchable()
                        ->helperText('Used for Bangla text (font-bangla), and as the automatic per-character fallback behind the sans and display fonts.'),

                    \Filament\Schemas\Components\Grid::make(4)
                        ->columnSpanFull()
                        ->schema([
                            \Filament\Forms\Components\Select::make(\App\Helpers\FontManager::settingKey($slug, 'font_base_size'))
                                ->label('Base Font Size (Root)')
                                ->options([
                                    '13px' => '13px',
                                    '14px' => '14px',
                                    '15px' => '15px',
                                    '16px' => '16px (Default)',
                                    '17px' => '17px',
                                    '18px' => '18px',
                                    '19px' => '19px',
                                    '20px' => '20px',
                                    '21px' => '21px',
                                    '22px' => '22px',
                                    '23px' => '23px',
                                    '24px' => '24px',
                                ])
                                ->default(\App\Helpers\FontManager::SIZE_DEFAULT),
                            \Filament\Forms\Components\Select::make(\App\Helpers\FontManager::settingKey($slug, 'font_sans_weight'))
                                ->label('Body Font Weight')
                                ->options([
                                    '300' => 'Light (300)',
                                    '400' => 'Normal (400)',
                                    '500' => 'Medium (500)',
                                    '600' => 'Semibold (600)',
                                    '700' => 'Bold (700)',
                                ])
                                ->default(\App\Helpers\FontManager::WEIGHT_DEFAULTS['sans']),
                            \Filament\Forms\Components\Select::make(\App\Helpers\FontManager::settingKey($slug, 'font_display_weight'))
                                ->label('Heading Font Weight')
                                ->options([
                                    '300' => 'Light (300)',
                                    '400' => 'Normal (400)',
                                    '500' => 'Medium (500)',
                                    '600' => 'Semibold (600)',
                                    '700' => 'Bold (700)',
                                    '800' => 'Extra Bold (800)',
                                ])
                                ->default(\App\Helpers\FontManager::WEIGHT_DEFAULTS['display']),
                            \Filament\Forms\Components\Select::make(\App\Helpers\FontManager::settingKey($slug, 'font_mono_weight'))
                                ->label('Mono Font Weight')
                                ->options([
                                    '300' => 'Light (300)',
                                    '400' => 'Normal (400)',
                                    '500' => 'Medium (500)',
                                    '600' => 'Semibold (600)',
                                    '700' => 'Bold (700)',
                                ])
                                ->default(\App\Helpers\FontManager::WEIGHT_DEFAULTS['mono']),
                        ]),

                    \Filament\Forms\Components\Toggle::make(\App\Helpers\FontManager::settingKey($slug, 'footer_match_theme'))
                        ->label('Match Footer Background with Theme Color')
                        ->helperText('If enabled, the footer background will dynamically use the dark primary color of the theme instead of static black.')
                        ->default(false)
                        ->columnSpanFull(),
                ]);
        })->values()->all();
    }

    /**
     * Font options for a role select, ensuring the currently stored value
     * remains a valid option even if it references a custom font that is no
     * longer present. Without this, saving the form unchanged would fail
     * validation with "The selected ... is invalid".
     *
     * @return array<string,string>
     */
    protected static function fontOptionsWithCurrent(string $slug, string $role): array
    {
        $options = \App\Helpers\FontManager::optionsForSelect($slug);

        $current = \App\Models\Setting::get(\App\Helpers\FontManager::settingKey($slug, "font_{$role}"));

        if ($current === null || isset($options[$current])) {
            return $options;
        }

        if (str_starts_with((string) $current, 'custom:')) {
            $id = substr($current, strlen('custom:'));
            foreach (\App\Helpers\FontManager::customFonts($slug) as $font) {
                if (($font['id'] ?? null) === $id) {
                    $options[$current] = '★ ' . ($font['name'] ?? $font['id']) . ' (Custom)';
                    return $options;
                }
            }
            // Orphaned custom font: keep the stored id selectable so the value
            // round-trips instead of failing validation.
            $options[$current] = '★ Custom Font (Missing)';
            return $options;
        }

        return $options;
    }

    protected static function updateOverridesLive($state, callable $set, callable $get): void
    {
        $mode = $get('theme_color_mode') ?? 'preset';
        $presetKey = $get('diu_color_palette') ?? 'diu';
        $manual = $get('diu_primary_color') ?? '';

        if ($mode === 'custom' && $manual !== '' && \App\Helpers\ColorPalette::isValidHex($manual)) {
            $generated = \App\Helpers\ColorPalette::fromBase($manual);
        } else {
            $base = \App\Helpers\ColorPalette::PRESETS[$presetKey]['base'] ?? \App\Helpers\ColorPalette::DEFAULT_BASE;
            if ($presetKey === 'diu') {
                $generated = \App\Helpers\ColorPalette::ORIGINAL;
            } else {
                $generated = \App\Helpers\ColorPalette::fromBase($base);
            }
        }

        foreach (\App\Helpers\ColorPalette::OVERRIDE_KEYS as $key) {
            $cssKey = '--color-' . str_replace('_', '-', $key);
            $newDefault = $generated[$cssKey] ?? null;
            if ($newDefault) {
                $set($key, $newDefault);
            }
        }
    }

    protected static function fontFormatFromPath(string $path): string
    {
        $ext = strtolower(pathinfo(parse_url($path, PHP_URL_PATH) ?: $path, PATHINFO_EXTENSION));
        return match ($ext) {
            'woff2' => 'woff2',
            'woff'  => 'woff',
            'ttf'   => 'truetype',
            'otf'   => 'opentype',
            default => 'woff2',
        };
    }

    public function save(): void
    {
        // canAccess() only requires View:SystemSettings, but this writes every
        // setting on the page. Public Livewire methods are reachable from the
        // browser without going through an action, so the check lives here.
        abort_unless(auth()->user()?->can('Update:SystemSettings'), 403);

        $data = $this->form->getState();

        if (isset($data['global_custom_fonts']) && is_array($data['global_custom_fonts'])) {
            foreach ($data['global_custom_fonts'] as $index => $font) {
                $file = $font['file'] ?? null;
                if (is_array($file)) {
                    $file = reset($file);
                }
                $font['file'] = is_string($file) ? $file : null;

                $fileOrUrl = $font['file'] ?: ($font['url'] ?? '');

                if (empty($font['id'])) {
                    $font['id'] = 'f' . substr(md5($fileOrUrl . time() . $index), 0, 8);
                }

                if (empty($font['format'])) {
                    $font['format'] = $font['file'] ? self::fontFormatFromPath($font['file']) : self::fontFormatFromPath($font['url'] ?? '');
                }

                if (empty($font['weight'])) {
                    $font['weight'] = '400';
                }

                if (empty($font['family'])) {
                    $font['family'] = $font['name'] ?? $font['id'] ?? 'Custom Font';
                }

                $data['global_custom_fonts'][$index] = $font;
            }
        }

        // Normalize single-image uploads (FileUpload returns an array).
        foreach (['branding_logo_image', \App\Helpers\MaintenanceMode::BACKGROUND_KEY] as $imageKey) {
            if (array_key_exists($imageKey, $data)) {
                $image = $data[$imageKey];
                if (is_array($image)) {
                    $image = empty($image) ? null : reset($image);
                }
                $data[$imageKey] = is_string($image) ? $image : null;
            }
        }

        // Save base color settings first so that subsequent defaultValueFor() calls resolve using the new base color/palette!
        if (isset($data['theme_color_mode'])) {
            Setting::set('theme_color_mode', $data['theme_color_mode']);
        }
        if (isset($data['diu_color_palette'])) {
            Setting::set('diu_color_palette', $data['diu_color_palette']);
        }
        if (isset($data['diu_primary_color'])) {
            Setting::set('diu_primary_color', $data['diu_primary_color']);
        }
        if (isset($data['appearance_mode'])) {
            Setting::set('appearance_mode', $data['appearance_mode']);
        }

        // Clear color cache immediately so ColorPalette::resolve() reads the newly saved base color
        \App\Helpers\ColorPalette::forgetCache();

        foreach ($data as $key => $value) {
            if (in_array($key, ['theme_color_mode', 'diu_color_palette', 'diu_primary_color', 'appearance_mode'], true)) {
                continue;
            }

            // Override fields show the auto-generated palette value in the UI
            // for visibility. If the admin left it unchanged (equal to the
            // generated default), treat it as "no override" so we don't persist
            // a redundant override and palette changes keep flowing through.
            if (in_array($key, \App\Helpers\ColorPalette::OVERRIDE_KEYS, true)) {
                $auto = \App\Helpers\ColorPalette::defaultValueFor($key);
                if ($value === null || ($auto !== null && strtolower((string) $value) === strtolower((string) $auto))) {
                    $value = null;
                }
            }

            Setting::set($key, $value);
        }

        // Clear cached color settings so the frontend reflects changes at once.
        if (array_intersect(array_keys($data), array_merge(
            ['diu_color_palette', 'diu_primary_color'],
            \App\Helpers\ColorPalette::OVERRIDE_KEYS,
            \App\Helpers\ColorPalette::SURFACE_KEYS
        ))) {
            \App\Helpers\ColorPalette::forgetCache();
        }

        Notification::make()
            ->success()
            ->title('Settings saved successfully')
            ->send();
    }

    public function resetColors(): void
    {
        abort_unless(auth()->user()?->can('Update:SystemSettings'), 403);

        \App\Helpers\ColorPalette::resetToDefaults();

        // Re-fill the form so the UI reflects the restored defaults. Override
        // fields are shown with their generated palette value (not null) for
        // visibility, while the stored state remains "no override".
        $resetOverrides = [];
        foreach (\App\Helpers\ColorPalette::OVERRIDE_KEYS as $key) {
            $resetOverrides[$key] = \App\Helpers\ColorPalette::defaultValueFor($key);
        }

        $resetSurfaces = [];
        foreach (\App\Helpers\ColorPalette::SURFACE_KEYS as $key) {
            $resetSurfaces[$key] = \App\Helpers\ColorPalette::SURFACE_META[$key]['default'] ?? null;
        }

        $this->form->fill(array_merge(
            $this->form->getState(),
            ['theme_color_mode' => 'preset', 'diu_color_palette' => 'diu', 'diu_primary_color' => null]
            + $resetOverrides
            + $resetSurfaces
        ));

        Notification::make()
            ->success()
            ->title('Colors reset to DIU defaults')
            ->send();
    }

    public function startBackgroundExport(): void
    {
        // Dispatches a full export of the database.
        abort_unless(auth()->user()?->can('Update:SystemSettings'), 403);

        $limit = (int) ($this->data['export_limit'] ?? 0);
        $provider = $this->data['export_provider'] ?? 'auto';
        $overwrite = (bool) ($this->data['export_overwrite'] ?? false);

        \App\Jobs\RunMasterExportJob::dispatch($limit, $provider, $overwrite);

        Notification::make()
            ->success()
            ->title('Master Export Job Dispatched!')
            ->body('The export process has been queued in the background. You can monitor it in Telescope under the Jobs tab.')
            ->send();
    }

    public function startBackgroundImport(): void
    {
        // Dispatches a master import that rewrites teacher data.
        abort_unless(auth()->user()?->can('Update:SystemSettings'), 403);

        $limit = (int) ($this->data['import_limit'] ?? 0);
        $dryRun = (bool) ($this->data['import_dry_run'] ?? false);
        $skipExisting = (bool) ($this->data['import_skip_existing'] ?? true);

        \App\Jobs\RunMasterImportJob::dispatch($limit, $dryRun, $skipExisting);

        Notification::make()
            ->success()
            ->title('Master Import Job Dispatched!')
            ->body('The import process has been queued in the background. You can monitor it in Telescope under the Jobs tab.')
            ->send();
    }

    /**
     * Fetch a token from the HR API and report whether the credentials work.
     */
    public function testHrApiConnection(): void
    {
        // Makes the server call an external system with stored credentials, and
        // public Livewire methods are reachable from the browser without going
        // through an action, so the check lives here.
        abort_unless(auth()->user()?->can('Update:SystemSettings'), 403);

        $result = app(\App\Services\HrApiService::class)->testConnection();

        Notification::make()
            ->title($result['ok'] ? 'HR API connection OK' : 'HR API connection failed')
            ->body($result['message'])
            ->status($result['ok'] ? 'success' : 'danger')
            ->persistent()
            ->send();
    }

    public function searchTeacherApi(): void
    {
        // Reads the ERP/legacy source; not a write, but not for read-only eyes.
        abort_unless(auth()->user()?->can('Update:SystemSettings'), 403);

        $query = trim($this->data['teacher_search_query'] ?? '');

        if (empty($query)) {
            Notification::make()->title('Please enter a search query or Employee ID.')->warning()->send();
            return;
        }

        $apiUrl = $this->data['teacher_integration_api_url'] ?? 'http://localhost:8000/api/v1/teachers/preview';
        $mappingSlug = $this->data['teacher_integration_mapping'] ?? 'erp_teacher_profile';

        try {
            $controller = app(\App\Http\Controllers\Api\V1\FrontendApiController::class);
            $request = \Illuminate\Http\Request::create($apiUrl, 'GET', ['q' => $query, 'employee_id' => $query, 'webpage' => $query]);
            $response = $controller->previewTeacherImport($request);

            $resData = json_decode($response->getContent(), true);

            if (empty($resData) || !($resData['success'] ?? false)) {
                Notification::make()->title('No teacher found matching query: ' . $query)->danger()->send();
                return;
            }

            $this->preview_overview = $resData['overview'] ?? [];
            $this->preview_raw_payload = $resData['raw_payload'] ?? [];
            $this->preview_exists_locally = (bool) ($resData['exists_locally'] ?? false);
            $this->preview_teacher_id = $resData['teacher_id'] ?? null;

            $tData = $this->preview_overview['Teacher'] ?? [];
            $uData = $this->preview_overview['User'] ?? [];
            $this->preview_teacher_name = trim(($tData['first_name'] ?? '') . ' ' . ($tData['last_name'] ?? '')) ?: ($uData['name'] ?? 'Teacher');

            Notification::make()
                ->title('Teacher Overview Generated')
                ->body(($this->preview_exists_locally ? 'Teacher ALREADY EXISTS locally. Clicking button below will MERGE/UPDATE.' : 'New Teacher profile ready for import.'))
                ->success()
                ->send();

        } catch (\Exception $e) {
            Notification::make()->title('Error searching teacher: ' . $e->getMessage())->danger()->send();
        }
    }

    public function importOrMergeTeacherFromSettings(): void
    {
        // Creates or overwrites a teacher profile from the previewed payload.
        abort_unless(auth()->user()?->can('Update:SystemSettings'), 403);

        if (empty($this->preview_raw_payload)) {
            Notification::make()->title('No teacher preview data to import.')->warning()->send();
            return;
        }

        $mappingSlug = $this->data['teacher_integration_mapping'] ?? 'erp_teacher_profile';

        try {
            $service = app(\App\Services\IntegrationService::class);
            $teacher = $service->importOrUpdateTeacher((array) $this->preview_raw_payload, $mappingSlug);

            if ($teacher) {
                $actionWord = $this->preview_exists_locally ? 'Merged & Updated' : 'Imported & Added';
                Notification::make()
                    ->title("Teacher Profile {$actionWord}!")
                    ->body("Teacher {$teacher->full_name} (Employee ID: {$teacher->employee_id}) has been saved to the database.")
                    ->success()
                    ->send();

                $this->resetTeacherPreview();
            } else {
                Notification::make()->title('Failed to import teacher.')->danger()->send();
            }
        } catch (\Exception $e) {
            Notification::make()->title('Import Error: ' . $e->getMessage())->danger()->send();
        }
    }

    public function resetTeacherPreview(): void
    {
        $this->preview_overview = null;
        $this->preview_raw_payload = null;
        $this->preview_exists_locally = false;
        $this->preview_teacher_name = null;
        $this->preview_teacher_id = null;
    }

    /**
     * The page's single save button.
     *
     * There used to be a second one floating at the bottom right of the form.
     * Two buttons doing the same thing is just a chance to wonder whether they
     * do; the header one is sticky (see the page view) so it stays in reach.
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('saveHeader')
                ->label('Save Settings')
                ->icon('heroicon-m-check')
                ->color('primary')
                ->action('save'),
        ];
    }
}
