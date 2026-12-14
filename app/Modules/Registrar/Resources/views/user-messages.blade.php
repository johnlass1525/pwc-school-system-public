{{-- Message System messages for the student on this page ($messages: list of texts), like the old system's box. --}}
@if (($messages ?? []) !== [])
    <div style="background: #7b78a8; color: #ffe94d; border: 1px solid #333; padding: .35rem .6rem; font-size: 1rem; line-height: 1.35; border-radius: .25rem;">
        <div>Message set for this user :</div>
        @foreach ($messages as $i => $message)
            <div>{{ $i + 1 }}. {{ $message }}</div>
        @endforeach
    </div>
@endif
