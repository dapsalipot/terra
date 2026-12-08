{{-- The trip form's "add a pickup/drop-off point" dialog. Empty until a host asks for it; the form is the same one the points page uses. --}}
<div>
    @if($open)
        <x-point-dialog :words="$words" :province="$province" :municipality="$municipality_id" :towns="$towns" :always="$always" :image="$image" :ask-town="$philippine" />
    @endif
</div>
