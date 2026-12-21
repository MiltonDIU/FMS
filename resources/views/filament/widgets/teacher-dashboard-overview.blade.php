<x-filament-widgets::widget>
    <style>
        /* Container - Use Filament's default background */
        .teacher-dashboard-overview-container {
            background: white;
            border-radius: 16px;
            overflow: hidden;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.08);
            display: flex;
            flex-direction: column;
            border: 1px solid #e5e7eb;
        }

        /* Dark mode adjustment */
        .dark .teacher-dashboard-overview-container {
            background: #18181B;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.3);
            border-color: #374151;
        }

        /* Header Section - Now using default colors */
        .profile-header {
            padding: 2rem;
            background: white;
            border-bottom: 1px solid #e5e7eb;
            display: flex;
            gap: 2rem;
            align-items: flex-start;
            flex-wrap: wrap;
        }

        .dark .profile-header {
            background: #18181B;
            border-bottom-color: #374151;
        }

        .profile-avatar-wrapper {
            flex-shrink: 0;
            position: relative;
        }

        .profile-avatar {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            border: 4px solid #e5e7eb;
            object-fit: cover;
            background: #f9fafb;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
        }

        .dark .profile-avatar {
            border-color: #4b5563;
            background: #18181B;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.3);
        }

        .profile-avatar-initial {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            border: 4px solid #e5e7eb;
            background: #f9fafb;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            font-weight: 800;
        }

        .dark .profile-avatar-initial {
            border-color: #4b5563;
            background: #18181B;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.3);
        }

        .profile-avatar-initial span {
            color: #4b5563;
        }

        .dark .profile-avatar-initial span {
            color: #d1d5db;
        }

        .profile-info {
            flex: 1;
            min-width: 300px;
        }

        .profile-name {
            font-size: 2rem;
            font-weight: 800;
            margin: 0;
            line-height: 1.2;
            color: #111827;
        }

        .dark .profile-name {
            color: #f9fafb;
        }

        .profile-designation {
            font-size: 1.1rem;
            margin-top: 0.25rem;
            font-weight: 500;
            color: #6b7280;
        }

        .dark .profile-designation {
            color: #9ca3af;
        }

        .profile-meta {
            margin-top: 1rem;
            display: flex;
            flex-wrap: wrap;
            gap: 0.75rem;
        }

        .meta-badge {
            display: inline-flex;
            align-items: center;
            gap: 0.4rem;
            padding: 0.35rem 0.85rem;
            background: #f3f4f6;
            border: 1px solid #e5e7eb;
            border-radius: 9999px;
            font-size: 0.85rem;
            font-weight: 600;
            color: #4b5563;
        }

        .dark .meta-badge {
            background: #18181B;
            border-color: #4b5563;
            color: #d1d5db;
        }

        /* Content Grid */
        .content-grid {
            display: grid;
            grid-template-columns: 2fr 1fr;
            gap: 0;
        }

        @media (max-width: 1024px) {
            .content-grid {
                grid-template-columns: 1fr;
            }
        }

        /* Stats Section */
        .stats-section {
            padding: 2rem;
        }

        .section-title {
            font-size: 1.1rem;
            font-weight: 700;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 0.5rem;
            color: #111827;
        }

        .dark .section-title {
            color: #f9fafb;
        }

        .stats-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
            gap: 1rem;
        }

        .stat-card {
            background: white;
            border: 1px solid #e5e7eb;
            border-radius: 12px;
            padding: 1.25rem;
            text-align: center;
            transition: all 0.3s ease;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.05), 0 2px 4px -1px rgba(0, 0, 0, 0.03);
        }

        .dark .stat-card {
            background: #18181B;
            border-color: #4b5563;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.2), 0 2px 4px -1px rgba(0, 0, 0, 0.1);
        }

        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        }

        .dark .stat-card:hover {
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.3), 0 10px 10px -5px rgba(0, 0, 0, 0.2);
        }

        .stat-value {
            display: block;
            font-size: 2rem;
            font-weight: 800;
            margin-bottom: 0.25rem;
            color: #111827;
        }

        .dark .stat-value {
            color: #f9fafb;
        }

        .stat-label {
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #6b7280;
        }

        .dark .stat-label {
            color: #9ca3af;
        }

        /* Side Panel */
        .side-panel {
            background: #f9fafb;
            padding: 2rem;
            font-size: 0.95rem;
            border-left: 1px solid #e5e7eb;
        }

        .dark .side-panel {
            background: #18181B;
            border-left-color: #4b5563;
        }

        .info-group {
            margin-bottom: 1.5rem;
        }

        .info-label {
            font-size: 0.75rem;
            text-transform: uppercase;
            margin-bottom: 0.5rem;
            font-weight: 600;
            letter-spacing: 0.05em;
            color: #6b7280;
        }

        .dark .info-label {
            color: #9ca3af;
        }

        .info-value {
            font-weight: 500;
            word-break: break-all;
            margin-bottom: 0.35rem;
            color: #111827;
        }

        .dark .info-value {
            color: #f3f4f6;
        }

        /* About Section */
        .about-section {
            margin-top: 2rem;
        }

        .about-content {
            background: #f9fafb;
            padding: 1rem;
            border-radius: 8px;
            font-size: 0.95rem;
            line-height: 1.6;
            color: #4b5563;
            box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.05), 0 1px 2px 0 rgba(0, 0, 0, 0.03);
        }

        .dark .about-content {
            background: #18181B;
            color: #d1d5db;
            box-shadow: 0 1px 3px 0 rgba(0, 0, 0, 0.2), 0 1px 2px 0 rgba(0, 0, 0, 0.1);
        }

        /* Social Links */
        .social-links {
            display: flex;
            gap: 0.75rem;
            flex-wrap: wrap;
            margin-top: 0.5rem;
        }

        .social-icon {
            width: 36px;
            height: 36px;
            background: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: transform 0.2s;
            text-decoration: none;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
            border: 1px solid #e5e7eb;
        }

        .dark .social-icon {
            background: #4b5563;
            border-color: #6b7280;
            box-shadow: 0 2px 8px rgba(0,0,0,0.2);
        }

        .social-icon,
        .social-icon * {
            color: #4b5563 !important;
        }

        .dark .social-icon,
        .dark .social-icon * {
            color: #d1d5db !important;
        }

        .social-icon:hover {
            transform: scale(1.1);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }

        .dark .social-icon:hover {
            box-shadow: 0 4px 12px rgba(0,0,0,0.3);
        }

        .social-icon img {
            width: 20px;
            height: 20px;
            object-fit: contain;
        }

        /* Welcome Section */
        .welcome-section {
            padding: 3rem;
            text-align: center;
            color: #111827;
        }

        .dark .welcome-section {
            color: #f9fafb;
        }

        .welcome-section h2 {
            margin-bottom: 0.5rem;
            font-size: 1.8rem;
            font-weight: 700;
            color: #111827;
        }

        .dark .welcome-section h2 {
            color: #f9fafb;
        }

        .welcome-section p {
            font-size: 1rem;
            color: #6b7280;
        }

        .dark .welcome-section p {
            color: #9ca3af;
        }

        /* Profile completion */
        .completion-head {
            display: flex;
            align-items: baseline;
            justify-content: space-between;
            gap: 1rem;
            margin-bottom: 0.5rem;
        }

        .completion-value {
            font-size: 1.75rem;
            font-weight: 700;
        }

        .completion-track {
            height: 10px;
            border-radius: 9999px;
            background: #e5e7eb;
            overflow: hidden;
        }

        .dark .completion-track {
            background: #374151;
        }

        .completion-fill {
            height: 100%;
            border-radius: 9999px;
        }

        .gap-list {
            list-style: none;
            padding: 0;
            margin: 0.25rem 0 0;
        }

        .gap-list li {
            display: flex;
            justify-content: space-between;
            gap: 1rem;
            padding: 0.4rem 0;
            border-bottom: 1px solid #f3f4f6;
            font-size: 0.9rem;
            color: #374151;
        }

        .dark .gap-list li {
            border-bottom-color: #27272a;
            color: #d1d5db;
        }

        .gap-main {
            display: flex;
            flex-direction: column;
            gap: 0.15rem;
            min-width: 0;
        }

        .gap-detail {
            font-size: 0.8rem;
            color: #6b7280;
        }

        .dark .gap-detail {
            color: #9ca3af;
        }

        .gap-count {
            color: #6b7280;
            white-space: nowrap;
        }

        .gap-count.is-warning {
            color: #b45309;
            font-weight: 600;
        }

        .muted-note,
        .muted-inline {
            color: #6b7280;
            font-size: 0.85rem;
            font-weight: 400;
        }

        .dark .muted-note,
        .dark .muted-inline {
            color: #9ca3af;
        }

        /* Profile status */
        .status-badges {
            display: flex;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .status-badge {
            padding: 0.3rem 0.75rem;
            border-radius: 9999px;
            font-size: 0.8rem;
            font-weight: 600;
            border: 1px solid transparent;
        }

        .status-badge.is-on {
            background: #dcfce7;
            color: #166534;
            border-color: #bbf7d0;
        }

        .status-badge.is-off {
            background: #fee2e2;
            color: #991b1b;
            border-color: #fecaca;
        }

        .status-badge.is-neutral {
            background: #f3f4f6;
            color: #4b5563;
            border-color: #e5e7eb;
        }

        .status-badge.is-warning {
            background: #fef3c7;
            color: #92400e;
            border-color: #fde68a;
        }

        .dark .status-badge.is-on { background: #14532d; color: #bbf7d0; border-color: #166534; }
        .dark .status-badge.is-off { background: #7f1d1d; color: #fecaca; border-color: #991b1b; }
        .dark .status-badge.is-neutral { background: #27272a; color: #d1d5db; border-color: #3f3f46; }
        .dark .status-badge.is-warning { background: #78350f; color: #fde68a; border-color: #92400e; }

        /* Links */
        .quick-links {
            display: flex;
            flex-direction: column;
            gap: 0.4rem;
        }

        .dash-link {
            font-weight: 600;
            font-size: 0.9rem;
            color: #034ea2;
            text-decoration: none;
        }

        .dash-link:hover {
            text-decoration: underline;
        }

        .dark .dash-link {
            color: #60a5fa;
        }

        /* Top Level Degree Badge */
        .degree-badge {
            background: #fef3c7 !important;
            border: 1px solid #fde68a !important;
            color: #92400e !important;
        }

        .dark .degree-badge {
            background: #78350f !important;
            border-color: #92400e !important;
            color: #fbbf24 !important;
        }
    </style>

    @php
        $teacher = $teacher ?? null;
        $user = auth()->user();
        $displayName = $teacher?->full_name ?: $user?->name ?: $user?->email ?: 'Teacher';
        // The model works out where a photograph lives; this used to paste the
        // legacy filename onto the old faculty host, which is going away.
        $avatarUrl = $teacher?->photo_url;
        $initial = strtoupper(substr($displayName, 0, 1));
    @endphp

    <div class="teacher-dashboard-overview-container">
        @if($teacher)
            {{-- Header --}}
            <div class="profile-header">
                {{-- Avatar --}}
                <div class="profile-avatar-wrapper">
                    @if($avatarUrl)
                        <img src="{{ $avatarUrl }}" alt="{{ $displayName }}" class="profile-avatar">
                    @else
                        <div class="profile-avatar-initial">
                            <span>{{ $initial }}</span>
                        </div>
                    @endif
                </div>

                {{-- Info --}}
                <div class="profile-info">
                    <h1 class="profile-name">{{ $displayName }}</h1>
                    <div class="profile-designation">
                        {{ $teacher->designation->name ?? 'Faculty Member' }} • {{ $teacher->department->name ?? 'Department' }}
                    </div>

                    <div class="profile-meta">
                        {{-- Status Badges --}}
                        @if($teacher->employmentStatus)
                            <div class="meta-badge">
                                🏢 {{ $teacher->employmentStatus->name }}
                            </div>
                        @endif

                        @if($teacher->jobType)
                            <div class="meta-badge">
                                💼 {{ $teacher->jobType->name }}
                            </div>
                        @endif

                        <div class="meta-badge">
                            📅 Joined: {{ $teacher->joining_date ? \Carbon\Carbon::parse($teacher->joining_date)->format('M d, Y') : 'N/A' }}
                        </div>

                        {{-- Reported Degree Indicator --}}
                        @php
                            $hasReportedDegree = $teacher->educations->contains(function ($education) {
                                return $education->degreeType && $education->degreeType->level && $education->degreeType->level->is_report;
                            });
                        @endphp

                        @if($hasReportedDegree)
                            <div class="meta-badge degree-badge">
                                🎓 Top Level Degree
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Main Content Grid --}}
            <div class="content-grid">
                {{-- Stats Column --}}
                <div class="stats-section">
                    <div class="section-title">
                        📊 Quick Stats
                    </div>
                    <div class="stats-cards">
                        <div class="stat-card">
                            <span class="stat-value">{{ $teacher->publications_count }}</span>
                            <span class="stat-label">Publications</span>
                        </div>
                        <div class="stat-card">
                            <span class="stat-value">{{ $teacher->awards_count }}</span>
                            <span class="stat-label">Awards</span>
                        </div>
                        <div class="stat-card">
                            <span class="stat-value">{{ $teacher->teaching_areas_count }}</span>
                            <span class="stat-label">Teaching Area</span>
                        </div>
                        <div class="stat-card">
                            <span class="stat-value">{{ $teacher->training_experiences_count }}</span>
                            <span class="stat-label">Trainings</span>
                        </div>
                        <div class="stat-card">
                            <span class="stat-value">{{ $teacher->job_experiences_count }}</span>
                            <span class="stat-label">Job Experience</span>
                        </div>
                        <div class="stat-card">
                            <span class="stat-value">{{ $teacher->research_interests_count }}</span>
                            <span class="stat-label">Research Interests</span>
                        </div>
                        <div class="stat-card">
                            <span class="stat-value">{{ $teacher->areas_of_expertise_count }}</span>
                            <span class="stat-label">Areas of Expertise</span>
                        </div>
                        <div class="stat-card">
                            <span class="stat-value">{{ $teacher->skills_count }}</span>
                            <span class="stat-label">Skills</span>
                        </div>
                        <div class="stat-card">
                            <span class="stat-value">{{ $teacher->memberships_count }}</span>
                            <span class="stat-label">Memberships</span>
                        </div>
                    </div>

                    {{-- Profile completion --}}
                    @php
                        $pct = max(0, min(100, (int) ($completion['percentage'] ?? 0)));
                        $barColor = $pct >= 80 ? '#16a34a' : ($pct >= 50 ? '#d97706' : '#dc2626');
                    @endphp
                    <div class="about-section">
                        <div class="section-title">✅ Profile Completion</div>
                        <div class="completion-head">
                            <span class="completion-value" style="color: {{ $barColor }};">{{ $pct }}%</span>
                            @if(!empty($links['edit']))
                                <a href="{{ $links['edit'] }}" class="dash-link">Edit profile →</a>
                            @endif
                        </div>
                        <div class="completion-track">
                            <div class="completion-fill" style="width: {{ $pct }}%; background: {{ $barColor }};"></div>
                        </div>
                        @if(!empty($completion['sections']))
                            <div class="info-label" style="margin-top: 1rem;">Still to complete</div>
                            <ul class="gap-list">
                                @foreach(array_slice($completion['sections'], 0, 6) as $section)
                                    <li>
                                        <div class="gap-main">
                                            <span>{{ $section['category'] }}</span>
                                            @if(!empty($section['details']))
                                                <span class="gap-detail">
                                                    {{ $section['details'][0] }}@if(count($section['details']) > 1) <span class="muted-inline">+{{ count($section['details']) - 1 }} more</span>@endif
                                                </span>
                                            @endif
                                        </div>
                                        <span class="gap-count {{ $section['warnings'] > 0 ? 'is-warning' : '' }}">
                                            {{ $section['count'] }} {{ \Illuminate\Support\Str::plural('item', $section['count']) }}
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p class="muted-note">Nothing left to complete.</p>
                        @endif
                    </div>

                    {{-- Profile status --}}
                    <div class="about-section">
                        <div class="section-title">🌐 Profile Status</div>
                        <div class="status-badges">
                            <span class="status-badge {{ $status['published'] ? 'is-on' : 'is-off' }}">
                                {{ $status['published'] ? 'Live on the public site' : 'Not on the public site' }}
                            </span>
                            <span class="status-badge {{ $status['is_public'] ? 'is-on' : 'is-off' }}">
                                {{ $status['is_public'] ? 'Publicly visible' : 'Hidden from public' }}
                            </span>
                            <span class="status-badge {{ $status['verified'] ? 'is-on' : 'is-off' }}">
                                {{ $status['verified'] ? 'Verified' : 'Not verified' }}
                            </span>
                            <span class="status-badge {{ $status['is_researcher'] ? 'is-on' : 'is-neutral' }}">
                                {{ $status['is_researcher'] ? 'In research directory' : 'Not in research directory' }}
                            </span>
                            @if($status['pending_changes'] > 0)
                                <span class="status-badge is-warning">
                                    {{ $status['pending_changes'] }} {{ \Illuminate\Support\Str::plural('change', $status['pending_changes']) }} awaiting approval
                                </span>
                            @endif
                        </div>
                    </div>

                    @if($teacher->bio)
                        <div class="about-section">
                            <div class="section-title">📝 About Me</div>
                            <div class="about-content">
                                {{ Str::limit(strip_tags($teacher->bio), 300) }}
                            </div>
                        </div>
                    @endif
                </div>

                {{-- Side Panel (Personal & Contact) --}}
                <div class="side-panel">
                    <div class="section-title">👤 Personal Details</div>

                    <div class="info-group">
                        <div class="info-label">CONTACT</div>
                        <div class="info-value">📧 {{ $teacher->secondary_email ?? $teacher->user?->email ?? 'N/A' }}</div>
                        <div class="info-value">📞 {{ $teacher->phone ?? 'N/A' }}</div>
                        @if($teacher->extension_no)
                            <div class="info-value">☎️ Ext. {{ $teacher->extension_no }}</div>
                        @endif
                        @if($teacher->office_room)
                            <div class="info-value">🚪 Room: {{ $teacher->office_room }}</div>
                        @endif
                    </div>

                    @if(!empty($administrativeRoles))
                        <div class="info-group">
                            <div class="info-label">ADMINISTRATIVE ROLES</div>
                            @foreach($administrativeRoles as $role)
                                <div class="info-value">🏛️ {{ $role }}</div>
                            @endforeach
                        </div>
                    @endif

                    @if(!empty($departmentAssignments))
                        <div class="info-group">
                            <div class="info-label">DEPARTMENTS</div>
                            @foreach($departmentAssignments as $assignment)
                                <div class="info-value">
                                    {{ $assignment['primary'] ? '⭐' : '•' }} {{ $assignment['name'] }}@if($assignment['job_type']) <span class="muted-inline">· {{ $assignment['job_type'] }}</span>@endif
                                    @if($assignment['primary'])<span class="muted-inline">(primary)</span>@endif
                                </div>
                            @endforeach
                        </div>
                    @endif

                    @if(!empty($links['public']) || !empty($links['edit']))
                        <div class="info-group">
                            <div class="info-label">QUICK LINKS</div>
                            <div class="quick-links">
                                @if(!empty($links['public']))
                                    <a href="{{ $links['public'] }}" target="_blank" rel="noopener" class="dash-link">View public profile ↗</a>
                                @endif
                                @if(!empty($links['share_image']))
                                    <a href="{{ $links['share_image'] }}" target="_blank" rel="noopener" class="dash-link">Share image ↗</a>
                                @endif
                                @if(!empty($links['edit']))
                                    <a href="{{ $links['edit'] }}" class="dash-link">Edit profile →</a>
                                @endif
                            </div>
                        </div>
                    @endif

                    <div class="info-group">
                        <div class="info-label">DETAILS</div>
                        <div class="info-value">🩸 Blood Group: {{ $teacher->bloodGroup->name ?? 'N/A' }}</div>
                        <div class="info-value">☪️ Religion: {{ $teacher->religion->name ?? 'N/A' }}</div>
                        <div class="info-value">🚻 Gender: {{ $teacher->gender->name ?? 'N/A' }}</div>
                        <div class="info-value">🌍 Nationality: {{ $teacher->country?->name ?? 'N/A' }}</div>
                    </div>

                    {{-- Social Links --}}
                    @if($teacher->socialLinks->count() > 0)
                        <div class="info-group">
                            <div class="info-label">SOCIAL & WEB</div>
                            <div class="social-links">
                                @foreach($teacher->socialLinks as $link)
                                    <a href="{{ $link->url }}" target="_blank" class="social-icon" title="{{ $link->platform->name ?? 'Link' }}">
                                        @if($link->platform && $link->platform->icon)
                                            <x-icon name="{{ $link->platform->icon }}" class="w-5 h-5" />
                                        @elseif($link->platform)
                                            {{ substr($link->platform->name, 0, 1) }}
                                        @else
                                            🔗
                                        @endif
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>

        @else
            <div class="welcome-section">
                <h2>Welcome!</h2>
                <p>Please setup your teacher profile to see your overview.</p>
            </div>
        @endif
    </div>
</x-filament-widgets::widget>
