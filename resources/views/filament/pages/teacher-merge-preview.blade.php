{{-- $preview is TeacherMerger::preview(): what => how many. --}}
<div style="font-size: .875rem; border: 1px solid rgb(229 231 235); border-radius: .5rem; padding: .75rem 1rem;">
    <div style="font-weight: 600; margin-bottom: .5rem;">What the merge will do</div>

    @if ($preview === [])
        <p style="color: rgb(107 114 128);">Nothing to move: the merged profile holds no records the kept one lacks.</p>
    @else
        <ul style="list-style: disc; padding-left: 1.25rem; margin: 0;">
            @foreach ($preview as $what => $n)
                <li><strong>{{ $n }}</strong> {{ str_replace('_', ' ', $what) }}</li>
            @endforeach
        </ul>
    @endif

    <p style="margin-top: .5rem; color: rgb(107 114 128);">
        Identical records stay behind instead of appearing twice. Where both profiles are on one paper the two credits
        become one, incentive amounts added. Then <strong>{{ trim($remove->first_name . ' ' . $remove->last_name) }}</strong>
        (#{{ $remove->id }}) is archived and removed from every list, and its login account switched off.
        Nothing is erased, but there is no undo button.
    </p>
</div>
