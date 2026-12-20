<?php

namespace App\Filament\Resources\Teachers\Schemas;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\Placeholder;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use App\Filament\Resources\Publications\Schemas\PublicationForm;
use App\Models\Author;
use App\Models\Teacher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

class TeacherForm
{
    /**
     * How many rows each windowed repeater loads at a time — first page and every
     * "Load more" click alike. Tune a repeater by changing its number here, or add
     * a relation to the list to start windowing it.
     *
     * @var array<string, int>
     */
    protected const WINDOWS = [
        'publications' => 10,
        'trainingExperiences' => 10,
        'teachingAreas' => 30,
        'researchInterests' => 30,
        'areasOfExpertise' => 30,
    ];

    /**
     * Per-request memo of relationship counts, so the "Load more" buttons don't
     * re-count on every render.
     *
     * @var array<string, int>
     */
    protected static array $relationCounts = [];

    /**
     * The organisations a row's institution, employer or training-centre
     * select offers: those of the right kind, in the row's country, that are
     * active or the teacher's own — and always the one the row already holds.
     *
     * The country narrows the list for picking; it was never meant to judge
     * what is already saved. Imported rows hold the organiser's country on the
     * organisation and the venue's on the row — a course run in Bangladesh by
     * Universiti Sains Malaysia — and 117 training rows were in that state.
     * Filtered out, the saved organisation showed as a bare id and the select
     * rejected it as invalid, so the whole profile refused to save over a
     * row nobody had touched. Kept in, it shows by name and saves as it is;
     * the teacher can still pick a better match.
     *
     * One group, so the search Filament adds afterwards narrows all of it
     * rather than only the half after the OR.
     */
    protected static function organizationOptions($query, Get $get, string $kind, string $field)
    {
        // created_by is a users id: the names this person added themselves,
        // still waiting for approval, are offered to them too.
        $userId = auth()->id();
        $countryId = $get('country_id');
        $current = $get($field);

        return $query
            ->where(function ($q) use ($kind, $countryId, $userId, $current) {
                $q->where(function ($q) use ($kind, $countryId, $userId) {
                    $q->where($kind, true)
                        ->when($countryId, fn ($q) => $q->where('country_id', $countryId))
                        ->where(function ($q) use ($userId) {
                            $q->where('is_active', true);
                            if ($userId) {
                                $q->orWhere('created_by', $userId);
                            }
                        });
                });

                if (filled($current) && is_scalar($current)) {
                    $q->orWhere($q->getModel()->getQualifiedKeyName(), $current);
                }
            })
            ->orderBy('name');
    }

    /** @return array<int, string> the repeaters that load a window at a time */
    public static function windowedRelations(): array
    {
        return array_keys(static::WINDOWS);
    }

    protected static function windowSize(string $relation): int
    {
        return static::WINDOWS[$relation] ?? 10;
    }

    /**
     * Loads a repeater's relationship only up to the page's current window, so a
     * teacher with hundreds of publications doesn't render them all on page load.
     * Pages opt in through App\Filament\Concerns\HasWindowedRepeaters.
     */
    protected static function window(string $relation, ?Closure $modifyQueryUsing = null): Closure
    {
        return function ($query, $livewire) use ($relation, $modifyQueryUsing) {
            if ($modifyQueryUsing) {
                $query = $modifyQueryUsing($query) ?? $query;
            }

            if (! method_exists($livewire, 'getRepeaterWindow')) {
                return $query;
            }

            $limit = $livewire->getRepeaterWindow($relation, static::windowSize($relation));

            return $limit > 0 ? $query->limit($limit) : $query;
        };
    }

    /**
     * The button that pulls in the rows the window left behind.
     */
    protected static function loadMore(string $relation, string $label): Actions
    {
        return Actions::make([
            Action::make("loadMore_{$relation}")
                ->label(fn ($record, $livewire): string => 'Load ' . static::remainingCount($record, $relation, $livewire) . ' more ' . $label)
                ->icon('heroicon-m-chevron-down')
                ->link()
                ->visible(fn ($record, $livewire): bool => static::remainingCount($record, $relation, $livewire) > 0)
                ->action(fn ($livewire) => $livewire->loadMoreRepeaterItems($relation, static::windowSize($relation))),
        ])->alignCenter();
    }

    protected static function remainingCount($record, string $relation, $livewire): int
    {
        if (! $record?->exists || ! method_exists($livewire, 'getRepeaterWindow')) {
            return 0;
        }

        $window = $livewire->getRepeaterWindow($relation, static::windowSize($relation));

        if ($window <= 0) {
            return 0;
        }

        $total = static::$relationCounts["{$record->getKey()}:{$relation}"] ??= $record->{$relation}()->count();

        return max(0, $total - $window);
    }

    /**
     * The rows the user actually removed: only ever rows that were loaded into
     * the form. Rows still outside the window are left alone.
     *
     * @param  array<mixed>|null  $state
     * @return array<int>
     */
    protected static function removedIds(Repeater $component, ?array $state): array
    {
        $loaded = $component->getCachedExistingRecords()
            ->map(fn ($record) => $record->getKey())
            ->all();

        $kept = collect($state ?? [])->pluck('id')->filter()->all();

        return array_values(array_diff($loaded, $kept));
    }

    public static function configure(Schema $schema, bool $isOwnProfile = false): Schema
    {
        return $schema
            ->components([
                Tabs::make('Teacher Profile')
                    ->vertical()
                    ->extraAttributes(['class' => 'responsive-vertical-tabs'])
                    ->tabs([
                        Tab::make('Basic Info')
                            ->icon('heroicon-o-user')
                            ->schema([
                                Grid::make(3)->schema([
                                    /*
                                     * The photograph is stored exactly as it
                                     * was taken.
                                     *
                                     * avatar() is not a styling helper. It
                                     * calls imageAspectRatio('1:1'),
                                     * automaticallyCropImagesToAspectRatio()
                                     * and automaticallyResizeImagesTo
                                     * Width/Height('500') — and FilePond runs
                                     * all of that in the browser, before the
                                     * upload. A studio portrait shot at 3:4,
                                     * shoulders and hands in frame, arrived
                                     * here as a 500x500 square: not cropped
                                     * for display, cropped away. Three
                                     * separate uploads of the same picture
                                     * landed at the same 88,697 bytes, because
                                     * the 600x800 file never left the browser.
                                     *
                                     * No conversion can answer that. Media
                                     * conversions run on the server, on
                                     * whatever arrived, and there is no way
                                     * back to pixels that were never sent.
                                     *
                                     * So the panel keeps its round, compact
                                     * look — that part of avatar() is welcome
                                     * — and the four settings that touch the
                                     * file are turned off again immediately
                                     * below. Every square this application
                                     * wants is cut afterwards, by the avatar
                                     * and avatar-sm conversions in the Teacher
                                     * model, from a master that still has the
                                     * whole person in it.
                                     *
                                     * The editor stays, so a badly framed shot
                                     * can still be straightened by hand, with
                                     * 4:5 offered as a preset because that is
                                     * the frame the themes draw faces in. What
                                     * is gone is the crop nobody asked for.
                                     *
                                     * conversion('avatar') is the other half of
                                     * that bargain. The panel is a small circle
                                     * and the master is now a 600x800 portrait,
                                     * so showing the master here would push a
                                     * whole studio photograph down the wire to
                                     * fill a disc — and a 3:4 picture in a
                                     * round frame is mostly the wrong parts of
                                     * it. The square is cut by the conversion
                                     * instead, on the server, from a file that
                                     * still has the whole person in it.
                                     *
                                     * Safe on the 1,843 photographs that have
                                     * never been through these conversions: the
                                     * component checks hasGeneratedConversion
                                     * and falls back to the original.
                                     *
                                     * One field, three pages — Edit, View and
                                     * My Profile all render this schema, and
                                     * the resource declares no infolist, so the
                                     * view page is this form with its controls
                                     * switched off.
                                     */
                                    SpatieMediaLibraryFileUpload::make('photo')
                                        ->collection('avatar')
                                        ->disk('public')
                                        ->conversion('avatar')
                                        ->avatar()
                                        ->imageAspectRatio(null)
                                        ->automaticallyCropImagesToAspectRatio(false)
                                        ->automaticallyResizeImagesToWidth(null)
                                        ->automaticallyResizeImagesToHeight(null)
                                        ->imageEditor()
                                        ->imageEditorAspectRatios([null, '4:5', '1:1'])
                                        ->belowContent(Schema::center([
                                            Text::make(new HtmlString(
                                                '<span style="font-size:1rem;text-align:center;">'
                                                . '<strong>Kindly upload a clear, formal photo with a plain background.</strong>'
                                                . '</span>'
                                            ))->hiddenOn('view'),
                                        ]))
                                        ->columnSpanFull()
                                        ->alignCenter(),
                                    Select::make('user_id')
                                        ->relationship('user', 'name')
                                        ->label('User Account')
                                        ->searchable()
                                        ->preload()
                                        ->hiddenOn('create')
                                        ->disabled(),
                                    /*
                                     * The primary department. Administrators
                                     * pick from every department. A teacher on
                                     * My Profile picks only among the
                                     * departments they are already assigned to:
                                     * the merge left 38 teachers in several,
                                     * and the one it made primary was not
                                     * always the right one. Filament checks the
                                     * saved value against this same query, so
                                     * a department outside the list is refused
                                     * on the server too.
                                     */
                                    Select::make('department_id')
                                        ->relationship(
                                            'department',
                                            'name',
                                            modifyQueryUsing: $isOwnProfile
                                                ? fn (Builder $query, ?Teacher $record): Builder => $query->whereIn(
                                                    'departments.id',
                                                    static::assignedDepartmentIds($record),
                                                )
                                                : null,
                                        )
                                        ->label('Department')
                                        ->helperText($isOwnProfile ? 'Choose your primary department from the departments you are assigned to.' : null)
                                        ->searchable()
                                        ->preload()
                                        ->required(),
                                    Select::make('designation_id')
                                        ->relationship('designation', 'name')
                                        ->label('Designation')
                                        ->searchable()
                                        ->preload()
                                        ->required()
                                        ->disabled($isOwnProfile)
                                        ->dehydrated(! $isOwnProfile),
                                    /*
                                     * There was an "Extra Designation" free-text
                                     * field here for the standing title some
                                     * people carry beside their rank — "Advisor",
                                     * "Director, MBA Program".
                                     *
                                     * It is gone, and so is the column. A post
                                     * somebody holds is an administrative role:
                                     * chosen from a list instead of typed, held
                                     * several at a time, scoped to the department
                                     * or faculty it is held over, and carrying
                                     * the dates it was held. Saying it twice is
                                     * what made three teachers read "Professor &
                                     * Professor" while the administrative role
                                     * beside them already said Dean.
                                     */
                                ]),
                                Grid::make(3)->schema([
                                    TextInput::make('employee_id')
                                        ->label('Employee ID')
                                        ->required()
                                        ->unique(ignoreRecord: true, modifyRuleUsing: function ($rule) use ($isOwnProfile) {
                                            if ($isOwnProfile && ($teacher = auth()->user()->teacher)) {
                                                return $rule->ignore($teacher->id);
                                            }
                                            return $rule;
                                        })
                                        ->maxLength(50)
                                        ->live(onBlur: true)
                                        ->hint(function ($state, $record) {
                                            if (empty($state)) return null;
                                            $exists = \App\Models\Teacher::where('employee_id', $state)
                                                ->when($record, fn($q) => $q->where('id', '!=', $record->id))
                                                ->exists();
                                            return $exists
                                                ? new \Illuminate\Support\HtmlString('<span class="text-danger-500">✗ Already taken</span>')
                                                : new \Illuminate\Support\HtmlString('<span class="text-success-500">✓ Available</span>');
                                        })
                                        ->disabled($isOwnProfile)
                                        ->dehydrated(! $isOwnProfile),
                                    TextInput::make('email')
                                        ->label('Login Email')
                                        ->email()
                                        ->required(fn ($record): bool => $record === null)
                                        ->unique('users', 'email', ignoreRecord: false, modifyRuleUsing: function ($rule, $record) use ($isOwnProfile) {
                                            if ($isOwnProfile) {
                                                return $rule->ignore(auth()->id());
                                            }
                                            if ($record && $record->user_id) {
                                                return $rule->ignore($record->user_id);
                                            }
                                            return $rule;
                                        })
                                        ->live(onBlur: true)
                                        ->hint(function ($state, $record) use ($isOwnProfile) {
                                            if (empty($state) || $isOwnProfile) return null;
                                            $query = \App\Models\User::where('email', $state);
                                            if ($record?->user_id) {
                                                $query->where('id', '!=', $record->user_id);
                                            }
                                            $exists = $query->exists();
                                            return $exists
                                                ? new \Illuminate\Support\HtmlString('<span class="text-danger-500">✗ Email already registered</span>')
                                                : new \Illuminate\Support\HtmlString('<span class="text-success-500">✓ Available</span>');
                                        })
                                        ->disabled($isOwnProfile)
                                        ->dehydrated(! $isOwnProfile),
                                    TextInput::make('webpage')
                                        ->label('Profile URL Slug')
                                        ->required()
                                        ->unique(ignoreRecord: true, modifyRuleUsing: function ($rule) use ($isOwnProfile) {
                                            if ($isOwnProfile && ($teacher = auth()->user()->teacher)) {
                                                return $rule->ignore($teacher->id);
                                            }
                                            return $rule;
                                        })
                                        ->alphaDash()
                                        ->maxLength(100)
                                        ->live(onBlur: true)
                                        ->hint(function ($state, $record) {
                                            if (empty($state)) return null;
                                            $exists = \App\Models\Teacher::where('webpage', $state)
                                                ->when($record, fn($q) => $q->where('id', '!=', $record->id))
                                                ->exists();
                                            return $exists
                                                ? new \Illuminate\Support\HtmlString('<span class="text-danger-500">✗ URL slug taken</span>')
                                                : new \Illuminate\Support\HtmlString('<span class="text-success-500">✓ Available</span>');
                                        })
                                        ->helperText('Letters, numbers, dashes only')
                                        ->disabled($isOwnProfile)
                                        ->dehydrated(! $isOwnProfile),
                                ]),
                                Grid::make(3)->schema([
                                    /*
                                     * Joining date (here) and leaving date (on
                                     * the Settings tab, beside the status)
                                     * describe the current or last period of
                                     * service; earlier periods are kept by
                                     * TeacherServicePeriods. HR's record, so a
                                     * teacher cannot change it on their own
                                     * profile.
                                     */
                                    DatePicker::make('joining_date')
                                        ->label('Joining Date')
                                        ->helperText('Of the current period of service — for a teacher who came back, the date they rejoined.')
                                        ->rule(fn (?\App\Models\Teacher $record, $get): \Closure => function (string $attribute, $value, \Closure $fail) use ($record, $get): void {
                                            // Rejoining: the new period must start after the last one ended.
                                            if (! $record || blank($value)
                                                || \App\Support\TeacherServicePeriods::isEndingStatus($get('employment_status_id'))
                                                || $record->servicePeriods()->where('ended', false)->exists()) {
                                                return;
                                            }
                                            $lastLeft = $record->servicePeriods()->where('ended', true)->max('left_on');
                                            if ($lastLeft && substr((string) $value, 0, 10) <= substr((string) $lastLeft, 0, 10)) {
                                                $fail('The teacher left on ' . substr((string) $lastLeft, 0, 10) . '; a rejoining date must come after that.');
                                            }
                                        })
                                        ->disabled($isOwnProfile)
                                        ->dehydrated(! $isOwnProfile),
                                    TextInput::make('work_location')->default('Main Campus')
                                        ->disabled($isOwnProfile)
                                        ->dehydrated(! $isOwnProfile),
                                    /*
                                     * The author id Scopus knows them by. The
                                     * column has been on the table unused and
                                     * unreachable; publication matching is the
                                     * obvious thing to want it for, and that
                                     * cannot start until somebody can type one
                                     * in.
                                     *
                                     * Left editable on a teacher's own profile,
                                     * unlike the joining date beside it. A
                                     * joining date is HR's record of them; a
                                     * Scopus id is their own, and they are the
                                     * one who can look it up.
                                     */
                                    TextInput::make('scopus_id')
                                        ->label('Scopus Author ID')
                                        ->maxLength(32)
                                        ->rule('regex:/^[0-9]*$/')
                                        ->helperText('Digits only, as it appears on the Scopus profile'),
                                ]),
                                /*
                                 * The whole name, left to right: Dr. | Md. |
                                 * Kamrul | Islam | PhD.
                                 *
                                 * The title and the qualifications became rows
                                 * of their own when the import stopped writing
                                 * "Professor" into a first name and "PhD" into
                                 * a surname. Nothing was then added to this
                                 * form, so 1,814 teachers carry a prefix that
                                 * nobody could see, correct or remove.
                                 */
                                Grid::make(5)->schema([
                                    Select::make('name_prefix_id')
                                        ->label('Title')
                                        ->relationship(
                                            'namePrefix',
                                            'name',
                                            fn (\Illuminate\Database\Eloquent\Builder $query) => $query
                                                ->where('name_prefixes.is_active', true)
                                                ->orderBy('name_prefixes.sort_order'),
                                        )
                                        ->searchable()
                                        ->preload()
                                        ->placeholder('None')
                                        ->helperText('Dr., Professor, Mr., Ms.'),

                                    TextInput::make('first_name')->required(),
                                    TextInput::make('middle_name'),
                                    TextInput::make('last_name')->required(),

                                    Select::make('academicSuffixes')
                                        ->label('Qualifications')
                                        /*
                                         * Both sides of this relationship have
                                         * a sort_order — the list's own, and
                                         * the pivot's, which is the order one
                                         * teacher wrote their qualifications
                                         * in. Filament joins the pivot to load
                                         * the options, so an unqualified
                                         * column name is ambiguous and MySQL
                                         * refuses the query outright.
                                         *
                                         * Qualified rather than reordered. The
                                         * relation already sorts by the pivot
                                         * and that ordering is what keeps a
                                         * teacher's "PhD, MBA" from coming
                                         * back as "MBA, PhD"; reorder() would
                                         * drop it to fix a name clash.
                                         */
                                        ->relationship(
                                            'academicSuffixes',
                                            'name',
                                            fn (\Illuminate\Database\Eloquent\Builder $query) => $query
                                                ->where('academic_suffixes.is_active', true)
                                                ->orderBy('academic_suffixes.sort_order'),
                                        )
                                        ->multiple()
                                        ->searchable()
                                        ->preload()
                                        // The order they are picked in is the
                                        // order they are written in: "PhD, MBA"
                                        // is not "MBA, PhD".
                                        ->helperText('PhD, MBBS — in the order they should read'),
                                ]),
                                Textarea::make('bio')
                                    ->rows(3)
                                    ->columnSpanFull(),
                            ]),

                        Tab::make('Contact Info')
                            ->icon('heroicon-o-map-pin')
                            ->schema([
                                Grid::make(3)->schema([
                                    TextInput::make('phone')->type('tel')->required(),
                                    TextInput::make('personal_phone'),
                                    TextInput::make('extension_no')
                                        ->label('Extension No')
                                        ->maxLength(20),
                                    TextInput::make('office_room'),
                                    TextInput::make('secondary_email')->email(),
                                ]),
                                Grid::make(2)->schema([
                                    Textarea::make('present_address')->rows(2),
                                    Textarea::make('permanent_address')->rows(2),
                                ]),
                            ]),

                        Tab::make('Personal Details')
                            ->icon('heroicon-o-identification')
                            ->schema([
                                Grid::make(3)->schema([
                                    DatePicker::make('date_of_birth'),
                                    Select::make('gender_id')
                                        ->relationship('gender', 'name', modifyQueryUsing: fn (\Illuminate\Database\Eloquent\Builder $query) => $query->orderBy('sort_order'))
                                        ->searchable()
                                        ->preload(),
                                    Select::make('blood_group_id')
                                        ->relationship('bloodGroup', 'name', modifyQueryUsing: fn (\Illuminate\Database\Eloquent\Builder $query) => $query->orderBy('sort_order'))
                                        ->searchable()
                                        ->preload(),
                                    Select::make('country_id')
                                        ->relationship('country', 'name', modifyQueryUsing: fn (\Illuminate\Database\Eloquent\Builder $query) => $query->orderBy('sort_order'))
                                        ->searchable()
                                        ->preload()
                                        ->default(fn () => \App\Models\Country::where('slug', 'bangladeshi')->first()?->id ?? \App\Models\Country::where('slug', 'bangladesh')->first()?->id),
                                    Select::make('religion_id')
                                        ->relationship('religion', 'name', modifyQueryUsing: fn (\Illuminate\Database\Eloquent\Builder $query) => $query->orderBy('sort_order'))
                                        ->searchable()
                                        ->preload(),
                                ]),
                            ]),

                        /*
                         * What used to be Academic Info, which was one textarea
                         * holding a comma-separated list. Interests are a list a
                         * teacher keeps, the same shape as their teaching areas,
                         * so they are kept the same way — a row each, in an order
                         * they chose, with room to say what the interest covers.
                         */
                        Tab::make('Research Interest')
                            ->icon('heroicon-o-academic-cap')
                            ->badge(fn ($record) => $record?->researchInterests()->count())
                            ->schema([
                                Repeater::make('researchInterests')
                                    ->relationship(modifyQueryUsing: static::window('researchInterests'))
                                    ->itemLabel(fn (array $state): ?string => $state['interest'] ?? null)
                                    ->schema([
                                        TextInput::make('interest')
                                            ->label('Research Interest / Area')
                                            ->required(),
                                        TextInput::make('description')
                                            ->label('Description / Notes'),
                                    ])
                                    ->columns(2)
                                    ->defaultItems(0)
                                    ->collapsed()
                                    ->reorderable()
                                    ->orderColumn('sort_order')
                                    ->deletable(true)
                                    ->addable(true)
                                    ->saveRelationshipsUsing(function (Repeater $component, $state, $record) {
                                        \App\Support\TeacherRelationWriter::save($record, 'researchInterests', $state ?? [], static::removedIds($component, $state));
                                    }),
                                static::loadMore('researchInterests', 'research interests'),
                            ]),

                        /*
                         * The research directory's list of what a researcher is
                         * expert in, imported from researchers.json. Kept apart
                         * from Research Interest, which is the teacher's own, and
                         * kept the same way: a row each, in an order chosen here.
                         */
                        Tab::make('Area of Expertise')
                            ->icon('heroicon-o-star')
                            ->badge(fn ($record) => $record?->areasOfExpertise()->count())
                            ->schema([
                                Repeater::make('areasOfExpertise')
                                    ->relationship(modifyQueryUsing: static::window('areasOfExpertise'))
                                    ->itemLabel(fn (array $state): ?string => $state['expertise'] ?? null)
                                    ->schema([
                                        TextInput::make('expertise')
                                            ->label('Area of Expertise')
                                            ->required(),
                                        TextInput::make('description')
                                            ->label('Description / Notes'),
                                    ])
                                    ->columns(2)
                                    ->defaultItems(0)
                                    ->collapsed()
                                    ->reorderable()
                                    ->orderColumn('sort_order')
                                    ->deletable(true)
                                    ->addable(true)
                                    ->saveRelationshipsUsing(function (Repeater $component, $state, $record) {
                                        \App\Support\TeacherRelationWriter::save($record, 'areasOfExpertise', $state ?? [], static::removedIds($component, $state));
                                    }),
                                static::loadMore('areasOfExpertise', 'areas of expertise'),
                            ]),

                        Tab::make('Educations')
                            ->icon('heroicon-o-book-open')
                            ->badge(fn ($record) => $record?->educations()->count())
                            ->schema([
                                Repeater::make('educations')
                                    ->relationship()
                                    ->itemLabel(function (array $state): ?string {
                                        $degree = \App\Models\DegreeType::find($state['degree_type_id'] ?? null)?->name ?? 'Degree';
                                        $inst = $state['institution'] ?? null;
                                        if (empty($inst) && !empty($state['educational_institution_id'])) {
                                            $inst = \App\Models\Organization::find($state['educational_institution_id'])?->name;
                                        }
                                        return $degree . ' - ' . ($inst ?? 'New Education');
                                    })
                                    ->schema([
                                        Select::make('_degree_level_id')
                                            ->label('Degree Level')
                                            ->options(\App\Models\DegreeLevel::orderBy('sort_order')->pluck('name', 'id'))
                                            ->placeholder('Select level first')
                                            ->live()
                                            ->afterStateUpdated(fn (callable $set) => $set('degree_type_id', null))
                                            ->dehydrated(false)
                                            ->columnSpan(1),
                                        Select::make('degree_type_id')
                                            ->label('Degree Type')
                                            ->relationship('degreeType', 'name', modifyQueryUsing: function ($query, $get) {
                                                $levelId = $get('_degree_level_id');
                                                if ($levelId) {
                                                    $query->where('degree_level_id', $levelId);
                                                }
                                                return $query->with('level')->orderBy('name');
                                            })
                                            ->getOptionLabelFromRecordUsing(fn ($record) => "{$record->level->name} - {$record->name}")
                                            ->searchable()
                                            ->preload()
                                            ->required()
                                            ->afterStateHydrated(function ($state, callable $set) {
                                                if ($state) {
                                                    $degreeType = \App\Models\DegreeType::find($state);
                                                    if ($degreeType) {
                                                        $set('_degree_level_id', $degreeType->degree_level_id);
                                                    }
                                                }
                                            })
                                            ->disabled(fn ($get) => !$get('_degree_level_id'))
                                            ->createOptionForm([
                                                Select::make('degree_level_id')
                                                    ->label('Level')
                                                    ->relationship('level', 'name')
                                                    ->required(),
                                                TextInput::make('code')
                                                    ->required()
                                                    ->unique('degree_types', 'code', modifyRuleUsing: function ($rule, $get) {
                                                        return $rule->where('degree_level_id', $get('degree_level_id'));
                                                    }),
                                                TextInput::make('name')
                                                    ->required()
                                                    ->unique('degree_types', 'name', modifyRuleUsing: function ($rule, $get) {
                                                        return $rule->where('degree_level_id', $get('degree_level_id'));
                                                    }),
                                            ])
                                            ->columnSpan(1),
                                          Select::make('major_id')
                                              ->label('Major / Field of Study')
                                              ->relationship(
                                                  'majorRelation',
                                                  'name',
                                                  modifyQueryUsing: function ($query) {
                                                      // created_by is a users id.
                                                      $userId = auth()->id();
                                                      return $query->where(function ($q) use ($userId) {
                                                          $q->where('is_active', true);
                                                          if ($userId) {
                                                              $q->orWhere('created_by', $userId);
                                                          }
                                                      })->orderBy('name');
                                                  }
                                              )
                                              ->searchable()
                                              ->preload()
                                              ->required()
                                              ->createOptionForm([
                                                  TextInput::make('name')
                                                      ->required()
                                                      ->maxLength(255),
                                              ])
                                              ->createOptionUsing(function (array $data) {
                                                  $teacherId = auth()->user()?->teacher?->id;
                                                  $record = \App\Models\Major::findOrCreateWithAutoApproval($data['name'], $teacherId);
                                                  return $record->id;
                                              })
                                              ->columnSpan(2),
                                          Select::make('country_id')
                                            ->label('Country')
                                            ->relationship('country', 'name')
                                            ->searchable()
                                            ->preload()
                                            ->default(fn () => \App\Models\Country::where('slug', 'bangladesh')->first()?->id)
                                            ->reactive(),
                                        Select::make('educational_institution_id')
                                            ->label('Institution')
                                            ->relationship(
                                                'educationalInstitution',
                                                'name',
                                                modifyQueryUsing: fn ($query, Get $get) => static::organizationOptions($query, $get, 'is_educational_institution', 'educational_institution_id')
                                            )
                                            ->allowHtml()
                                            ->getOptionLabelFromRecordUsing(function ($record) {
                                                if ($record->parent) {
                                                    return "{$record->name} <span style='font-size: 10px; color: #9ca3af; display: block;'>Under: {$record->parent->name}</span>";
                                                }
                                                return $record->name;
                                            })
                                            ->searchable()
                                            ->preload()
                                            ->required()
                                            ->createOptionForm([
                                                TextInput::make('name')
                                                    ->required()
                                                    ->maxLength(255),
                                            ])
                                            ->createOptionUsing(function (array $data, Get $get) {
                                                $teacherId = auth()->user()?->teacher?->id;
                                                $countryId = $get('../../country_id') ?? $get('../country_id') ?? $get('country_id');
                                                $record = \App\Models\Organization::findOrCreateWithAutoApproval($data['name'], $teacherId, $countryId, ['is_educational_institution' => true]);
                                                return $record->id;
                                            }),
                                        TextInput::make('passing_year')
                                            ->label('Passing Year')
                                            ->numeric()
                                            ->minValue(1950)
                                            ->maxValue(date('Y') + 5),
                                        TextInput::make('duration')
                                            ->placeholder('e.g., 4 years')
                                            ->maxLength(50),
                                        Select::make('result_type_id')
                                            ->label('Result Type')
                                            ->relationship('resultType', 'type_name')
                                            ->searchable()
                                            ->preload()
                                            ->required()
                                            ->live()
                                            ->columnSpan(2),
                                        TextInput::make('cgpa')
                                            ->label('CGPA/GPA')
                                            ->numeric()
                                            ->step(0.01)
                                            ->minValue(0)
                                            ->maxValue(fn ($get) => (float) ($get('scale') ?? 5.0))
                                            ->hidden(function ($get) {
                                                $resultTypeId = $get('result_type_id');
                                                if (!$resultTypeId) return true;
                                                $resultType = \App\Models\ResultType::find($resultTypeId);
                                                return !in_array($resultType?->type_name, ['CGPA', 'GPA']);
                                            }),
                                        TextInput::make('scale')
                                            ->label('Out of (Scale)')
                                            ->numeric()
                                            ->step(0.1)
                                            ->default(4.0)
                                            ->minValue(1)
                                            ->maxValue(10)
                                            ->hidden(function ($get) {
                                                $resultTypeId = $get('result_type_id');
                                                if (!$resultTypeId) return true;
                                                $resultType = \App\Models\ResultType::find($resultTypeId);
                                                return !in_array($resultType?->type_name, ['CGPA', 'GPA']);
                                            }),
                                        TextInput::make('grade')
                                            ->label(function ($get) {
                                                $resultTypeId = $get('result_type_id');
                                                $typeName = $resultTypeId ? \App\Models\ResultType::find($resultTypeId)?->type_name : null;
                                                return match ($typeName) {
                                                    'Division' => 'Division / Class',
                                                    'Pass/Fail' => 'Status (Pass / Fail)',
                                                    default => 'Grade / Class / Division',
                                                };
                                            })
                                            ->placeholder(function ($get) {
                                                $resultTypeId = $get('result_type_id');
                                                $typeName = $resultTypeId ? \App\Models\ResultType::find($resultTypeId)?->type_name : null;
                                                return match ($typeName) {
                                                    'Division' => 'e.g., First Division, First Class, Distinction',
                                                    'Pass/Fail' => 'e.g., Pass, Fail',
                                                    default => 'e.g., First Class, A+, Pass',
                                                };
                                            })
                                            ->maxLength(200)
                                            ->hidden(function ($get) {
                                                $resultTypeId = $get('result_type_id');
                                                if (!$resultTypeId) return true;
                                                $resultType = \App\Models\ResultType::find($resultTypeId);
                                                return !in_array($resultType?->type_name, ['Division', 'Grade', 'Pass/Fail', 'Honours', 'Rank']);
                                            })
                                            ->columnSpan(function ($get) {
                                                $resultTypeId = $get('result_type_id');
                                                $typeName = $resultTypeId ? \App\Models\ResultType::find($resultTypeId)?->type_name : null;
                                                return in_array($typeName, ['Pass/Fail', 'Division', 'Grade']) ? 2 : 1;
                                            }),
                                        TextInput::make('marks')
                                            ->label(function ($get) {
                                                $resultTypeId = $get('result_type_id');
                                                $typeName = $resultTypeId ? \App\Models\ResultType::find($resultTypeId)?->type_name : null;
                                                return $typeName === 'Percentage' ? 'Percentage' : 'Obtained Marks (Optional)';
                                            })
                                            ->placeholder(function ($get) {
                                                $resultTypeId = $get('result_type_id');
                                                $typeName = $resultTypeId ? \App\Models\ResultType::find($resultTypeId)?->type_name : null;
                                                return $typeName === 'Percentage' ? 'e.g., 85.50' : 'e.g., 1058';
                                            })
                                            ->suffix(function ($get) {
                                                $resultTypeId = $get('result_type_id');
                                                $typeName = $resultTypeId ? \App\Models\ResultType::find($resultTypeId)?->type_name : null;
                                                return $typeName === 'Percentage' ? '%' : null;
                                            })
                                            ->numeric()
                                            ->step(0.01)
                                            ->minValue(0)
                                            ->maxValue(function ($get) {
                                                $resultTypeId = $get('result_type_id');
                                                $typeName = $resultTypeId ? \App\Models\ResultType::find($resultTypeId)?->type_name : null;
                                                return $typeName === 'Percentage' ? 100 : 999999.99;
                                            })
                                            ->helperText(function ($get) {
                                                $resultTypeId = $get('result_type_id');
                                                $typeName = $resultTypeId ? \App\Models\ResultType::find($resultTypeId)?->type_name : null;
                                                return in_array($typeName, ['Division', 'Grade']) ? 'Total marks obtained' : null;
                                            })
                                            ->hidden(function ($get) {
                                                $resultTypeId = $get('result_type_id');
                                                if (!$resultTypeId) return true;
                                                $resultType = \App\Models\ResultType::find($resultTypeId);
                                                return !in_array($resultType?->type_name, ['Division', 'Grade', 'Percentage', 'Points', 'Honours']);
                                            })
                                            ->columnSpan(function ($get) {
                                                $resultTypeId = $get('result_type_id');
                                                $typeName = $resultTypeId ? \App\Models\ResultType::find($resultTypeId)?->type_name : null;
                                                return $typeName === 'Percentage' ? 2 : 1;
                                            }),
                                        TextInput::make('total_marks')
                                            ->label('Total Marks (Optional)')
                                            ->placeholder('e.g., 1600 or 1000')
                                            ->numeric()
                                            ->step(0.01)
                                            ->minValue(0)
                                            ->maxValue(999999.99)
                                            ->helperText(function ($get) {
                                                $resultTypeId = $get('result_type_id');
                                                $typeName = $resultTypeId ? \App\Models\ResultType::find($resultTypeId)?->type_name : null;
                                                return in_array($typeName, ['Division', 'Grade']) ? 'Maximum possible exam marks' : null;
                                            })
                                            ->hidden(function ($get) {
                                                $resultTypeId = $get('result_type_id');
                                                if (!$resultTypeId) return true;
                                                $resultType = \App\Models\ResultType::find($resultTypeId);
                                                return !in_array($resultType?->type_name, ['Division', 'Grade', 'Points', 'Honours']);
                                            })
                                            ->columnSpan(1),
                                    ])
                                    ->columns(2)
                                    ->defaultItems(0)
                                    ->collapsed()
                                    ->reorderable()
                                    ->orderColumn('sort_order')
                                    ->deletable(true)
                                    ->addable(true)
                                    ->saveRelationshipsUsing(function (Repeater $component, $state, $record) {
                                        \App\Support\TeacherRelationWriter::save($record, 'educations', $state ?? []);
                                    }),
                            ]),

                        Tab::make('Publications')
                            ->icon('heroicon-o-document-text')
                            ->badge(fn ($record) => $record?->publications()->count())
                            ->schema([
                                Repeater::make('publications')
                                    ->relationship(modifyQueryUsing: static::window('publications'))
                                    ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                                    ->schema([
                                        \Filament\Schemas\Components\Group::make()
                                            ->schema([
                                                \Filament\Schemas\Components\Section::make('Publication Details')
                                                    ->schema([
                                                        Select::make('faculty_id')
                                                            ->label('Faculty')
                                                            ->relationship('faculty', 'name')
                                                            ->searchable()
                                                            ->preload()
                                                            ->live()
                                                            ->afterStateUpdated(fn (callable $set) => $set('department_id', null)),
                                                        Select::make('department_id')
                                                            ->label('Department')
                                                            ->relationship('department', 'name', modifyQueryUsing: function ($query, callable $get) {
                                                                $facultyId = $get('faculty_id');
                                                                if (!$facultyId) {
                                                                    return $query;
                                                                }
                                                                return $query->where('faculty_id', $facultyId);
                                                            })
                                                            ->searchable()
                                                            ->preload(),
                                                        Select::make('publication_type_id')
                                                            ->relationship('type', 'name')
                                                            ->required(),
                                                        Select::make('publication_linkage_id')
                                                            ->relationship('linkage', 'name')
                                                            ->required(),
                                                        Select::make('publication_quartile_id')
                                                            ->relationship('quartile', 'name'),
                                                        Select::make('grant_type_id')
                                                            ->relationship('grant', 'name'),
                                                        Select::make('research_collaboration_id')
                                                            ->relationship('collaboration', 'name'),
                                                    ])->columns(3)->collapsible(),
                                                \Filament\Schemas\Components\Section::make('Core Information')
                                                    ->schema([
                                                        TextInput::make('title')
                                                            ->required()
                                                            ->columnSpanFull(),
                                                        Textarea::make('abstract')
                                                            ->columnSpanFull(),
                                                        TextInput::make('research_area')
                                                            ->columnSpanFull(),
                                                        Textarea::make('keywords')
                                                            ->columnSpanFull(),
                                                    ])->collapsible(),
                                            ])
                                            ->columnSpan(1),
                                        \Filament\Schemas\Components\Group::make()
                                            ->schema([


                                                \Filament\Schemas\Components\Section::make('Journal / Conference')
                                                    ->schema([
                                                        TextInput::make('journal_name'),
                                                        \App\Support\LenientUrl::field(TextInput::make('journal_link')),
                                                        DatePicker::make('publication_date'),
                                                        TextInput::make('publication_year')->numeric(),
                                                    ])->columns(2)->collapsible(),


                                                \Filament\Schemas\Components\Section::make('Authorship')
                                                    ->description('Select teachers (permanent faculty) or external authors. If not in the list, click "New Author" above to add them.')
                                                    ->headerActions([
                                                        Action::make('create_author')
                                                            ->label('New Author')
                                                            ->icon('heroicon-o-user-plus')
                                                            ->color('gray')
                                                            ->modalHeading('Create New Author')
                                                            ->modalDescription('Add a new external, guest, or student author to the database.')
                                                            ->modalWidth('lg')
                                                            ->model(Author::class)
                                                            ->schema(PublicationForm::getAuthorOptionForm())
                                                            ->action(function (array $data) {
                                                                PublicationForm::handleCreateAuthorOption($data);
                                                            }),
                                                    ])
                                                    ->schema([
                                                        Select::make('first_author_id')
                                                            ->label('First Author')
                                                            ->searchable()
                                                            ->getSearchResultsUsing(fn (string $search) => PublicationForm::searchAuthors($search))
                                                            ->getOptionLabelUsing(fn ($value) => PublicationForm::authorLabel($value))
                                                            ->afterStateHydrated(function ($component, $record) {
                                                                if (!$record) return null;
                                                                $pivot = DB::table('publication_authors')
                                                                    ->where('publication_id', $record->id)
                                                                    // A refusal is not shown as a choice to undo; PublicationAuthorship keeps it.
                                                                    ->where('confirmation_status', '!=', \App\Support\PublicationAuthorship::DECLINED)
                                                                    ->where('author_role', 'first')
                                                                    ->first();
                                                                if ($pivot) {
                                                                    $component->state($pivot->authorable_type . ':' . $pivot->authorable_id);
                                                                }
                                                            }),

                                                        Select::make('corresponding_author_id')
                                                            ->label('Corresponding Author')
                                                            ->searchable()
                                                            ->getSearchResultsUsing(fn (string $search) => PublicationForm::searchAuthors($search))
                                                            ->getOptionLabelUsing(fn ($value) => PublicationForm::authorLabel($value))
                                                            ->afterStateHydrated(function ($component, $record) {
                                                                if (!$record) return null;
                                                                $pivot = DB::table('publication_authors')
                                                                    ->where('publication_id', $record->id)
                                                                    // A refusal is not shown as a choice to undo; PublicationAuthorship keeps it.
                                                                    ->where('confirmation_status', '!=', \App\Support\PublicationAuthorship::DECLINED)
                                                                    ->where('author_role', 'corresponding')
                                                                    ->first();
                                                                if ($pivot) {
                                                                    $component->state($pivot->authorable_type . ':' . $pivot->authorable_id);
                                                                }
                                                            }),

                                                        Select::make('co_author_ids')
                                                            ->label('Co-Authors')
                                                            ->multiple()
                                                            ->searchable()
                                                            ->getSearchResultsUsing(fn (string $search) => PublicationForm::searchAuthors($search))
                                                            ->getOptionLabelsUsing(fn (array $values) => PublicationForm::authorLabels($values))
                                                            ->afterStateHydrated(function ($component, $record) {
                                                                if (!$record) return null;
                                                                $pivots = DB::table('publication_authors')
                                                                    ->where('publication_id', $record->id)
                                                                    // A refusal is not shown as a choice to undo; PublicationAuthorship keeps it.
                                                                    ->where('confirmation_status', '!=', \App\Support\PublicationAuthorship::DECLINED)
                                                                    ->where('author_role', 'co_author')
                                                                    ->orderBy('sort_order')
                                                                    ->get();
                                                                $component->state($pivots->map(fn ($pivot) => $pivot->authorable_type . ':' . $pivot->authorable_id)->toArray());
                                                            }),
                                                    ])->columns(3),



                                                \Filament\Schemas\Components\Section::make('Metrics')
                                                    ->schema([
                                                        TextInput::make('h_index'),
                                                        TextInput::make('citescore')->numeric(),
                                                        TextInput::make('impact_factor')->numeric(),
                                                    ])->columns(3)->collapsible(),
                                                 \Filament\Schemas\Components\Section::make('Status & Flags')
                                                    ->schema([
                                                        Toggle::make('student_involvement'),
                                                        Toggle::make('is_featured')
                                                            ->disabled(function () {
                                                                $user = auth()->user();
                                                                if (!$user) return true;
                                                                if ($user->hasRole(['super_admin', 'admin', 'registrar', 'dean', 'head', 'research_team'])) return false;
                                                                if ($user->administrativeRoles()->where('administrative_role_user.is_active', true)->exists()) return false;
                                                                return $user->hasRole('teacher') || $user->isTeacher();
                                                            })
                                                            ->helperText(function () {
                                                                $user = auth()->user();
                                                                if (!$user) return null;
                                                                $isTeacherOnly = ($user->hasRole('teacher') || $user->isTeacher())
                                                                    && !$user->hasRole(['super_admin', 'admin', 'registrar', 'dean', 'head', 'research_team'])
                                                                    && !$user->administrativeRoles()->where('administrative_role_user.is_active', true)->exists();
                                                                return $isTeacherOnly ? 'Featured status can only be set by administrators or role managers.' : null;
                                                            }),
                                                        // Status is set automatically based on approval settings
                                                    ])->columns(2)->collapsible(),
                                            ])
                                            ->columnSpan(1),
                                    ])
                                    ->columns(2)
                                    ->defaultItems(0)
                                    ->collapsed()
                                    ->reorderable()
                                    ->orderColumn('publications.sort_order')
                                    ->deletable(true)
                                    ->addable(true)
                                    ->saveRelationshipsUsing(function (Repeater $component, $state, $record) {
                                        \App\Support\TeacherRelationWriter::save($record, 'publications', $state ?? [], static::removedIds($component, $state));
                                    }),
                                static::loadMore('publications', 'publications'),
                            ]),

                        Tab::make('Job Experience')
                            ->icon('heroicon-o-briefcase')
                            ->badge(fn ($record) => $record?->jobExperiences()->count())
                            ->schema([
                                Repeater::make('jobExperiences')
                                    ->relationship()
                                    ->itemLabel(function (array $state): ?string {
                                        $position = $state['position'] ?? '';
                                        if (empty($position) && !empty($state['position_id'])) {
                                            $position = \App\Models\Position::find($state['position_id'])?->name;
                                        }
                                        $organization = $state['organization'] ?? '';
                                        if (empty($organization) && !empty($state['organization_id'])) {
                                            $organization = \App\Models\Organization::find($state['organization_id'])?->name;
                                        }
                                        return ($position ?: '') . ' at ' . ($organization ?: '');
                                    })
                                    ->schema([
                                        Select::make('position_id')
                                            ->label('Position')
                                            ->relationship(
                                                'positionRelation',
                                                'name',
                                                modifyQueryUsing: function ($query) {
                                                    // created_by is a users id.
                                                    $userId = auth()->id();
                                                    return $query->where(function ($q) use ($userId) {
                                                        $q->where('is_active', true);
                                                        if ($userId) {
                                                            $q->orWhere('created_by', $userId);
                                                        }
                                                    })->orderBy('name');
                                                }
                                            )
                                            ->searchable()
                                            ->preload()
                                            ->required()
                                            ->createOptionForm([
                                                TextInput::make('name')
                                                    ->required()
                                                    ->maxLength(255),
                                            ])
                                            ->createOptionUsing(function (array $data) {
                                                $teacherId = auth()->user()?->teacher?->id;
                                                $record = \App\Models\Position::findOrCreateWithAutoApproval($data['name'], $teacherId);
                                                return $record->id;
                                            }),
                                        Select::make('country_id')
                                            ->label('Country')
                                            ->relationship('countryRelation', 'name')
                                            ->searchable()
                                            ->preload()
                                            ->default(fn () => \App\Models\Country::where('slug', 'bangladesh')->first()?->id)
                                            ->reactive(),
                                        Select::make('organization_id')
                                            ->label('Organization')
                                            ->relationship(
                                                'organizationRelation',
                                                'name',
                                                modifyQueryUsing: fn ($query, Get $get) => static::organizationOptions($query, $get, 'is_employer', 'organization_id')
                                            )
                                            ->allowHtml()
                                            ->getOptionLabelFromRecordUsing(function ($record) {
                                                if ($record->parent) {
                                                    return "{$record->name} <span style='font-size: 10px; color: #9ca3af; display: block;'>Under: {$record->parent->name}</span>";
                                                }
                                                return $record->name;
                                            })
                                            ->searchable()
                                            ->preload()
                                            ->required()
                                            ->createOptionForm([
                                                TextInput::make('name')
                                                    ->required()
                                                    ->maxLength(255),
                                            ])
                                            ->createOptionUsing(function (array $data, Get $get) {
                                                $teacherId = auth()->user()?->teacher?->id;
                                                $countryId = $get('../../country_id') ?? $get('../country_id') ?? $get('country_id');
                                                $record = \App\Models\Organization::findOrCreateWithAutoApproval($data['name'], $teacherId, $countryId, ['is_employer' => true]);
                                                return $record->id;
                                            }),
                                        DatePicker::make('start_date')->required(),
                                        DatePicker::make('end_date'),
                                        Toggle::make('is_current')->label('Currently Working'),
                                        TextInput::make('department'),
                                        Textarea::make('responsibilities')->label('Responsibilities')->columnSpanFull(),
                                    ])
                                    ->columns(3)
                                    ->defaultItems(0)
                                    ->collapsed()
                                    ->reorderable()
                                    ->orderColumn('sort_order')
                                    ->deletable(true)
                                    ->addable(true)
                                    ->saveRelationshipsUsing(function (Repeater $component, $state, $record) {
                                        \App\Support\TeacherRelationWriter::save($record, 'jobExperiences', $state ?? []);
                                    }),
                            ]),

                        Tab::make('Training Experience')
                            ->icon('heroicon-o-academic-cap')
                            ->badge(fn ($record) => $record?->trainingExperiences()->count())
                            ->schema([
                                Repeater::make('trainingExperiences')
                                    ->relationship(modifyQueryUsing: static::window('trainingExperiences'))
                                    ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                                    ->schema([
                                        TextInput::make('title')->required(),
                                        Select::make('country_id')
                                            ->label('Country')
                                            ->relationship('countryRelation', 'name')
                                            ->searchable()
                                            ->preload()
                                            ->default(fn () => \App\Models\Country::where('slug', 'bangladesh')->first()?->id)
                                            ->reactive(),
                                        Select::make('organization_id')
                                             ->label('Training Center / Organization')
                                             ->relationship(
                                                 'organizationRelation',
                                                 'name',
                                                 modifyQueryUsing: fn ($query, Get $get) => static::organizationOptions($query, $get, 'is_training_center', 'organization_id')
                                             )
                                             ->allowHtml()
                                             ->getOptionLabelFromRecordUsing(function ($record) {
                                                 if ($record->parent) {
                                                     return "{$record->name} <span style='font-size: 10px; color: #9ca3af; display: block;'>Under: {$record->parent->name}</span>";
                                                 }
                                                 return $record->name;
                                             })
                                             ->searchable()
                                             ->preload()
                                             ->createOptionForm([
                                                 TextInput::make('name')
                                                     ->required()
                                                     ->maxLength(255),
                                             ])
                                             ->createOptionUsing(function (array $data, Get $get) {
                                                 $teacherId = auth()->user()?->teacher?->id;
                                                 $countryId = $get('../../country_id') ?? $get('../country_id') ?? $get('country_id');
                                                 $record = \App\Models\Organization::findOrCreateWithAutoApproval($data['name'], $teacherId, $countryId, ['is_training_center' => true]);
                                                 return $record->id;
                                             }),
                                         TextInput::make('category'),
                                        TextInput::make('year')->numeric(),
                                        DatePicker::make('completion_date'),
                                        TextInput::make('duration_days')->numeric()->label('Duration (Days)'),
                                        Toggle::make('is_online')->label('Online'),
                                        Textarea::make('description')->columnSpanFull(),
                                    ])
                                    ->columns(2)
                                    ->defaultItems(0)
                                    ->collapsed()
                                    ->reorderable()
                                    ->orderColumn('sort_order')
                                    ->deletable(true)
                                    ->addable(true)
                                    ->saveRelationshipsUsing(function (Repeater $component, $state, $record) {
                                        \App\Support\TeacherRelationWriter::save($record, 'trainingExperiences', $state ?? [], static::removedIds($component, $state));
                                    }),
                                static::loadMore('trainingExperiences', 'trainings'),
                            ]),

                        Tab::make('Awards')
                            ->icon('heroicon-o-trophy')
                            ->badge(fn ($record) => $record?->awards()->count())
                            ->schema([
                                Repeater::make('awards')
                                    ->relationship()
                                    ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                                    ->schema([
                                        TextInput::make('title')
                                            ->required()
                                            ->columnSpan(2),
                                        TextInput::make('awarding_body')
                                            ->columnSpan(2),
                                        Select::make('type')
                                            ->options([
                                                'award' => 'Award',
                                                'scholarship' => 'Scholarship',
                                                'recognition' => 'Recognition',
                                                'appreciation' => 'Appreciation',
                                                'other' => 'Other',
                                            ])
                                            ->default('award')
                                            ->required(),
                                        DatePicker::make('date'),
                                        TextInput::make('year')
                                            ->numeric()
                                            ->rules(['integer', 'min:1900', 'max:' . (date('Y') + 10)]),
                                        FileUpload::make('attachment')
                                            ->directory('awards-attachments')
                                            ->downloadable(),
                                        Textarea::make('remarks')
                                            ->rows(2)
                                            ->columnSpanFull(),
                                    ])
                                    ->columns(3)
                                    ->defaultItems(0)
                                    ->collapsed()
                                    ->reorderable()
                                    ->orderColumn('sort_order')
                                    ->deletable(true)
                                    ->addable(true)
                                    ->saveRelationshipsUsing(function (Repeater $component, $state, $record) {
                                        \App\Support\TeacherRelationWriter::save($record, 'awards', $state ?? []);
                                    }),
                            ]),
                        Tab::make('Skills')
                            ->icon('heroicon-o-sparkles')
                            ->badge(fn ($record) => $record?->skills()->count())
                            ->schema([
                                Repeater::make('skills')
                                    ->relationship(
                                        name: 'skills',
                                        modifyQueryUsing: fn ($query) => $query->orderBy('sort_order')
                                    )
                                    ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                                    ->schema([
                                        TextInput::make('name')->required(),
                                        Select::make('proficiency')
                                            ->options([
                                                'Beginner' => 'Beginner',
                                                'Intermediate' => 'Intermediate',
                                                'Expert' => 'Expert',
                                            ]),
                                    ])
                                    ->columns(2)
                                    ->defaultItems(0)
                                    ->collapsed()
                                    ->reorderable()
                                    ->orderColumn('sort_order')
                                    ->deletable(true)
                                    ->addable(true)
                                    ->saveRelationshipsUsing(function (Repeater $component, $state, $record) {
                                        \App\Support\TeacherRelationWriter::save($record, 'skills', $state ?? []);
                                    }),
                            ]),

                        Tab::make('Teaching Areas')
                            ->icon('heroicon-o-presentation-chart-line')
                            ->badge(fn ($record) => $record?->teachingAreas()->count())
                            ->schema([
                                Repeater::make('teachingAreas')
                                    ->relationship(modifyQueryUsing: static::window('teachingAreas'))
                                    ->itemLabel(fn (array $state): ?string => $state['area'] ?? null)
                                    ->schema([
                                        TextInput::make('area')
                                            ->label('Teaching Area / Subject')
                                            ->required(),
                                        TextInput::make('description')
                                            ->label('Description / Notes'),
                                    ])
                                    ->columns(2)
                                    ->defaultItems(0)
                                    ->collapsed()
                                    ->reorderable()
                                    ->orderColumn('sort_order')
                                    ->deletable(true)
                                    ->addable(true)
                                    ->saveRelationshipsUsing(function (Repeater $component, $state, $record) {
                                        \App\Support\TeacherRelationWriter::save($record, 'teachingAreas', $state ?? [], static::removedIds($component, $state));
                                    }),
                                static::loadMore('teachingAreas', 'teaching areas'),
                            ]),

                        Tab::make('Memberships')
                            ->icon('heroicon-o-building-office-2')
                            ->badge(fn ($record) => $record?->memberships()->count())
                            ->schema([
                                Repeater::make('memberships')
                                    ->relationship()
                                    ->itemLabel(fn (array $state): ?string => \App\Models\Organization::find($state['membership_organization_id'] ?? null)?->name)
                                    ->schema([
                                        Select::make('membership_organization_id')
                                            ->label('Organization')
                                            ->relationship(
                                                'membershipOrganization',
                                                'name',
                                                modifyQueryUsing: fn ($query) => $query->where('is_professional_body', true)
                                                    ->where('is_active', true)
                                                    ->orderBy('name')
                                            )
                                            ->searchable()
                                            ->preload()
                                            ->createOptionForm([
                                                TextInput::make('name')
                                                    ->required()
                                                    ->maxLength(255),
                                            ])
                                            ->createOptionUsing(function (array $data) {
                                                $teacherId = auth()->user()?->teacher?->id;
                                                $org = \App\Models\Organization::findOrCreateWithAutoApproval(
                                                    $data['name'],
                                                    $teacherId,
                                                    null,
                                                    ['is_professional_body' => true]
                                                );
                                                return $org->id;
                                            })
                                            ->required(),
                                        Select::make('record_type')
                                            ->label('Record Type')
                                            ->options([
                                                'membership' => 'Membership',
                                                'affiliation' => 'Affiliation',
                                            ])
                                            ->default('membership')
                                            ->required(),
                                        Select::make('membership_type_id')
                                            ->label('Membership Type')
                                            ->relationship('membershipType', 'name', modifyQueryUsing: fn ($query) => $query->where('is_active', true)->orderBy('sort_order'))
                                            ->searchable()
                                            ->preload(),
                                        TextInput::make('position')
                                            ->label('Position / Role')
                                            ->maxLength(255),
                                        TextInput::make('membership_id')
                                            ->label('Membership ID'),
                                        Select::make('scope')
                                            ->label('Scope')
                                            ->options([
                                                'local' => 'Local',
                                                'national' => 'National',
                                                'international' => 'International',
                                            ]),
                                        DatePicker::make('start_date')
                                            ->label('Start Date'),
                                        DatePicker::make('end_date')
                                            ->label('End Date'),
                                        Select::make('status')
                                            ->options([
                                                'active' => 'Active',
                                                'inactive' => 'Inactive',
                                                'expired' => 'Expired',
                                            ])
                                            ->default('active'),
                                        \App\Support\LenientUrl::field(TextInput::make('url'))
                                            ->label('Verification URL')
                                            ->maxLength(500)
                                            ->columnSpanFull(),
                                        Textarea::make('description')
                                            ->label('Notes')
                                            ->columnSpanFull()
                                            ->rows(2),
                                    ])
                                    ->columns(3)
                                    ->defaultItems(0)
                                    ->collapsed()
                                    ->reorderable()
                                    ->orderColumn('sort_order')
                                    ->deletable(true)
                                    ->addable(true)
                                    ->saveRelationshipsUsing(function (Repeater $component, $state, $record) {
                                        \App\Support\TeacherRelationWriter::save($record, 'memberships', $state ?? []);
                                    }),
                            ]),

                        Tab::make('Social Links')
                            ->icon('heroicon-o-link')
                            ->badge(fn ($record) => $record?->socialLinks()->count())
                            ->schema([
                                Repeater::make('socialLinks')
                                    ->relationship()
                                    ->orderColumn('sort_order')
                                    ->reorderable()
                                    ->itemLabel(fn (array $state): ?string => \App\Models\SocialMediaPlatform::find($state['social_media_platform_id'] ?? null)?->name)
                                    ->schema([
                                        Select::make('social_media_platform_id')
                                            ->label('Platform')
                                            ->relationship('platform', 'name', modifyQueryUsing: fn (\Illuminate\Database\Eloquent\Builder $query) => $query->orderBy('sort_order'))
                                            ->searchable()
                                            ->preload()
                                            ->required()
                                            ->reactive()
                                            ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                $username = $get('username');
                                                if ($state && $username) {
                                                    $platform = \App\Models\SocialMediaPlatform::find($state);
                                                    if ($platform) {
                                                        $set('url', $platform->buildUrl($username));
                                                    }
                                                }
                                            })
                                            ->rules([
                                                function ($get) {
                                                    return function (string $attribute, $value, \Closure $fail) use ($get) {
                                                        $platform = \App\Models\SocialMediaPlatform::find($value);
                                                        if (!$platform || $platform->allow_multiple) return;

                                                        $rows = $get('../../socialLinks');
                                                        if (!is_array($rows)) return;

                                                        $count = collect($rows)->where('social_media_platform_id', $value)->count();
                                                        if ($count > 1) {
                                                            $fail("The {$platform->name} platform allows only one link.");
                                                        }
                                                    };
                                                }
                                            ]),
                                        TextInput::make('username')
                                            ->required()
                                            ->reactive()
                                            ->afterStateUpdated(function ($state, callable $set, callable $get) {
                                                $platformId = $get('social_media_platform_id');
                                                if ($platformId && $state) {
                                                    $platform = \App\Models\SocialMediaPlatform::find($platformId);
                                                    if ($platform) {
                                                        $set('url', $platform->buildUrl($state));
                                                    }
                                                }
                                            }),
                                        \App\Support\LenientUrl::field(TextInput::make('url'))
                                            ->required()
                                            ->dehydrated(),
                                    ])
                                    ->columns(3)
                                    ->defaultItems(0)
                                    ->collapsed()
                                    ->deletable(true)
                                    ->addable(true)
                                    ->saveRelationshipsUsing(function (Repeater $component, $state, $record) {
                                        \App\Support\TeacherRelationWriter::save($record, 'socialLinks', $state ?? []);
                                    }),
                            ]),

                        Tab::make('Documents')
                            ->icon('heroicon-o-document-duplicate')
                            ->schema([
                                Section::make('Documents & Certificates')
                                    ->schema([
                                        SpatieMediaLibraryFileUpload::make('documents')
                                            ->collection('documents')
                                            ->disk('public')
                                            ->multiple()
                                            ->downloadable(),
                                    ])->collapsed(),
                            ]),

                        Tab::make('Settings')
                            ->icon('heroicon-o-cog-6-tooth')
                            ->schema([
                                Grid::make(3)->schema([
                                    Select::make('employment_status_id')
                                        ->relationship('employmentStatus', 'name')
                                        ->label('Employment Status')
                                        ->searchable()
                                        ->preload()
                                        ->required()
                                        ->live()
                                        ->afterStateUpdated(function ($state, callable $set) {
                                            if ($state) {
                                                $status = \App\Models\EmploymentStatus::find($state);
                                                if ($status) {
                                                    // Check specifically for 'retired' slug
                                                    if ($status->slug === 'retired') {
                                                        $set('is_archived', true);
                                                        $set('is_active', false);
                                                        $set('is_public', false);
                                                    } else {
                                                        // Strictly enforce is_active based on check_active for other statuses
                                                        $set('is_active', $status->check_active);
                                                        $set('is_public', $status->check_active);
                                                        // Ensure archived is false if status is active
                                                        if ($status->check_active) {
                                                            $set('is_archived', false);
                                                        }
                                                    }

                                                    // Auto-disable login_allowed if status forbids login
                                                    if (!$status->allow_login) {
                                                        $set('login_allowed', false);
                                                    }

                                                    // Active means serving: no leaving date. Choosing
                                                    // it again for someone who left is how a rejoin
                                                    // starts, and the old date would block the save.
                                                    if ($status->slug === 'active') {
                                                        $set('leaving_date', null);
                                                    }
                                                }
                                            }
                                        })
                                        ->disabled($isOwnProfile)
                                        ->dehydrated(! $isOwnProfile),
                                    /*
                                     * Last working day of the current or last
                                     * period of service. It goes with the
                                     * employment status, so it follows the same
                                     * rule: whoever may change the status sets
                                     * the date, and a teacher changes neither
                                     * on their own profile. Both sit in the
                                     * Settings section, so they are approved
                                     * together where approval applies.
                                     */
                                    DatePicker::make('leaving_date')
                                        ->label('Leaving Date')
                                        ->helperText('Last working day. Read-only while the status is Active; choose another status to set it. Required for Retired, Resigned or Terminated.')
                                        ->required(fn ($get): bool => ! $isOwnProfile
                                            && in_array(
                                                \App\Support\TeacherServicePeriods::statusSlug($get('employment_status_id')),
                                                \App\Support\TeacherServicePeriods::LEAVING_DATE_REQUIRED,
                                                true,
                                            ))
                                        ->rule(fn ($get): \Closure => function (string $attribute, $value, \Closure $fail) use ($get, $isOwnProfile): void {
                                            if ($isOwnProfile) {
                                                return;
                                            }
                                            $joined = $get('joining_date');
                                            if (filled($value) && filled($joined) && substr((string) $value, 0, 10) < substr((string) $joined, 0, 10)) {
                                                $fail('The leaving date is before the joining date. If the teacher has rejoined, clear the leaving date and set the new joining date.');
                                            }
                                        })
                                        ->disabled(fn ($get): bool => $isOwnProfile
                                            || \App\Support\TeacherServicePeriods::statusSlug($get('employment_status_id')) === 'active')
                                        ->dehydrated(! $isOwnProfile),
                                    \Filament\Forms\Components\Placeholder::make('service_periods')
                                        ->label('Service at DIU')
                                        ->visible(fn (?\App\Models\Teacher $record): bool => $record !== null)
                                        ->content(fn (?\App\Models\Teacher $record): \Illuminate\Support\HtmlString => \App\Support\TeacherServicePeriods::describe($record)),
                                    Select::make('job_type_id')
                                        ->relationship('jobType', 'name')
                                        ->label('Job Type')
                                        ->searchable()
                                        ->preload()
                                        ->required()
                                        ->disabled($isOwnProfile)
                                        ->dehydrated(! $isOwnProfile),
                                    Select::make('profile_status')
                                        // "archived" is a value the column allows and the
                                        // import gave every archived teacher. Without it
                                        // here the stored value was not an option, the
                                        // required check failed, and no archived profile
                                        // could be saved.
                                        ->options([
                                            'draft' => 'Draft',
                                            'pending' => 'Pending Review',
                                            'approved' => 'Approved',
                                            'rejected' => 'Rejected',
                                            'archived' => 'Archived',
                                        ])
                                        ->default('draft')
                                        ->required()
                                        ->disabled($isOwnProfile)
                                        ->dehydrated(! $isOwnProfile),
                                    Toggle::make('is_public')
                                        ->label('Publicly Visible')
                                        ->helperText('Automatically disabled when account is inactive')
                                        ->live() // Make reactive to user input
                                        ->afterStateUpdated(function ($state, callable $set, Get $get) {
                                            if ($state === true) {
                                                if (! $get('is_active')) {
                                                    $set('is_public', false);
                                                    \Filament\Notifications\Notification::make()
                                                        ->warning()
                                                        ->title('Cannot Make Public')
                                                        ->body('The teacher account must be active before it can be made publicly visible.')
                                                        ->send();
                                                }
                                            }
                                        })
                                        ->disabled($isOwnProfile)
                                        ->dehydrated(! $isOwnProfile),
                                    Toggle::make('is_active')
                                        ->label('Active Account')
                                        ->helperText('Controlled by Employment Status (retired/resigned/terminated/suspended = inactive)')
                                        ->default(true)
                                        ->live()
                                        ->afterStateUpdated(function ($state, callable $set, Get $get) {
                                            if ($state === true) {
                                                // Check if current employment status allows activation
                                                $statusId = $get('employment_status_id');
                                                if ($statusId) {
                                                    $status = \App\Models\EmploymentStatus::find($statusId);
                                                    if ($status && !$status->check_active) {
                                                        // Status forbids activation - revert and warn
                                                        $set('is_active', false);
                                                        \Filament\Notifications\Notification::make()
                                                            ->warning()
                                                            ->title('Cannot Activate Account')
                                                            ->body("The current employment status '{$status->name}' requires the account to be inactive. Please change the status first.")
                                                            ->send();
                                                        return;
                                                    }
                                                }
                                                $set('is_archived', false);
                                            } else {
                                                $set('is_public', false);
                                            }
                                        })
                                        ->disabled($isOwnProfile)
                                        ->dehydrated(! $isOwnProfile),
                                    Toggle::make('login_allowed')
                                        ->label('Login Allowed')
                                        ->helperText('If disabled, teacher will not be able to log in (unless overridden globally)')
                                        ->default(true)
                                        ->disabled(function (Get $get) use ($isOwnProfile) {
                                            if ($isOwnProfile) {
                                                return true;
                                            }
                                            $statusId = $get('employment_status_id');
                                            if ($statusId) {
                                                $status = \App\Models\EmploymentStatus::find($statusId);
                                                if ($status && !$status->allow_login) {
                                                    return true;
                                                }
                                            }
                                            return false;
                                        })
                                        ->dehydrated(! $isOwnProfile),
                                    Toggle::make('is_archived')
                                        ->label('Archived')
                                        ->helperText('Cannot be archived if account is active')
                                        ->live()
                                        ->afterStateUpdated(function ($state, callable $set) {
                                            if ($state === true) {
                                                $set('is_active', false);
                                                $set('is_public', false);
                                                // Auto-set to Retired status
                                                $retiredStatus = \App\Models\EmploymentStatus::where('slug', 'retired')->first();
                                                if ($retiredStatus) {
                                                    $set('employment_status_id', $retiredStatus->id);
                                                }
                                            }
                                        })
                                        ->disabled($isOwnProfile)
                                        ->dehydrated(! $isOwnProfile),
                                    TextInput::make('sort_order')->numeric()
                                        ->default(fn () => (\App\Models\Teacher::max('sort_order') ?? \App\Models\Teacher::count()) + 1)
                                        ->required()
                                        ->disabled($isOwnProfile)
                                        ->dehydrated(! $isOwnProfile),
                                ]),

                                /*
                                 * Where this teacher actually teaches, read
                                 * only.
                                 *
                                 * A teacher can belong to several departments
                                 * — 54 of them do, and the merge that folded
                                 * duplicate profiles together is what gave
                                 * some of them a second one — but the profile
                                 * showed a single department_id and nothing
                                 * else, so the rest were invisible here.
                                 *
                                 * Shown rather than edited because the pivot
                                 * is owned elsewhere: assignments are made on
                                 * the Department Teachers screen, which also
                                 * records who assigned them. Two places to
                                 * change one thing is how they drift apart.
                                 */
                                \Filament\Forms\Components\Placeholder::make('department_assignments')
                                    ->label('Department assignments')
                                    ->columnSpanFull()
                                    ->content(fn (?\App\Models\Teacher $record): \Illuminate\Support\HtmlString => new \Illuminate\Support\HtmlString(
                                        static::departmentAssignmentTags($record)
                                    )),
                            ]),
                    ])->columnSpanFull(),

                // On the administrator's edit page and the teacher's own
                // My Profile: keep this save as a full restore point. Each page
                // decides when it applies. Not a teacher column, never saved.
                \Filament\Forms\Components\Checkbox::make('save_full_snapshot')
                    ->label('Save a full snapshot of this profile (restore point)')
                    ->helperText('Keeps the whole profile as it stands after this save, so it can be rolled back to later. Without it, only the sections you change are recorded.')
                    ->default(false)
                    ->dehydrated(false)
                    ->visible(fn ($livewire): bool => ($livewire instanceof \App\Filament\Resources\Teachers\Pages\EditTeacher
                            || $livewire instanceof \App\Filament\Pages\MyProfile)
                        && $livewire->canSaveFullSnapshot())
                    ->columnSpanFull(),
            ]);
    }


    /**
     * Every department a teacher is assigned to, as one read-only tag each.
     *
     * A tag carries the job type recorded against that assignment, because it
     * is per-assignment rather than per-teacher: somebody can be Regular in
     * their own department and Visiting Faculty in another, and the single
     * Job Type field above cannot say that.
     *
     * The department the profile itself points at is marked as primary and
     * sorted first. It is the one the public directory lists them under, and
     * on a teacher with eight assignments that is the only way to tell which.
     */
    /**
     * The departments a teacher may make primary from their own profile: their
     * live assignments, plus the current primary so the saved value always has
     * a label even if its assignment was removed.
     *
     * @return array<int, int>
     */
    protected static function assignedDepartmentIds(?Teacher $record): array
    {
        if (! $record?->exists) {
            return [];
        }

        return DB::table('department_teacher')
            ->where('teacher_id', $record->id)
            ->whereNull('deleted_at')
            ->pluck('department_id')
            ->push($record->department_id)
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    protected static function departmentAssignmentTags(?\App\Models\Teacher $record): string
    {
        if (! $record?->exists) {
            return '<span class="text-sm text-gray-500 dark:text-gray-400">'
                . 'Assignments can be made once the profile has been saved.</span>';
        }

        $rows = \Illuminate\Support\Facades\DB::table('department_teacher as dt')
            ->leftJoin('departments as d', 'd.id', '=', 'dt.department_id')
            ->leftJoin('job_types as jt', 'jt.id', '=', 'dt.job_type_id')
            ->where('dt.teacher_id', $record->id)
            ->whereNull('dt.deleted_at')
            ->orderBy('dt.sort_order')
            ->orderBy('d.name')
            ->get(['d.id as department_id', 'd.name as department', 'jt.name as job_type']);

        if ($rows->isEmpty()) {
            return '<span class="text-sm text-gray-500 dark:text-gray-400">'
                . 'Not assigned to any department yet.</span>';
        }

        // The primary first. It is the one the public directory lists them
        // under, and it was landing eighth of eight on the teacher who has
        // most. The rest keep the order the pivot gave them.
        $rows = $rows->sortByDesc(
            fn (object $row): bool => (int) $row->department_id === (int) $record->department_id
        )->values();

        /*
         * Filament's own badge, rendered rather than imitated.
         *
         * The teachers list shows departments and job types as badges, and a
         * hand-rolled span with inline colours drifts from them the moment the
         * palette or the dark theme changes. Rendering the component is the
         * only version of "looks like the list" that stays true.
         *
         * Primary carries the panel's colour and a star; the rest stay grey,
         * so the department the public directory lists them under is findable
         * among eight. The star is titled, because a colour on its own says
         * nothing to somebody who cannot see it.
         */
        $badges = $rows->map(fn (object $row): array => [
            'label' => implode(' · ', array_filter([
                $row->department ?? 'Unknown department',
                $row->job_type,
            ])),
            'is_primary' => (int) $row->department_id === (int) $record->department_id,
        ])->all();

        return \Illuminate\Support\Facades\Blade::render(
            <<<'BLADE'
            <div class="flex flex-wrap items-center gap-1.5">
                @foreach ($badges as $badge)
                    <x-filament::badge
                        :color="$badge['is_primary'] ? 'primary' : 'gray'"
                        :icon="$badge['is_primary'] ? 'heroicon-m-star' : null"
                        :tooltip="$badge['is_primary'] ? 'Primary department' : null"
                    >
                        {{ $badge['label'] }}
                    </x-filament::badge>
                @endforeach
            </div>
            BLADE,
            ['badges' => $badges],
        );
    }
}
