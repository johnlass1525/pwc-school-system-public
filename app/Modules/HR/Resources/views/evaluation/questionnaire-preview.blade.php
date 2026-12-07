<div class="space-y-4">
    @if ($questionnaire['instructions'])
        <p>{{ $questionnaire['instructions'] }}</p>
    @endif
    @if ($questionnaire['ratings'])
        <p class="text-sm">{{ collect($questionnaire['ratings'])->map(fn ($rating, $score) => "$score $rating")->implode(' · ') }}</p>
    @endif
    @foreach ($questionnaire['groups'] as $group)
        <section class="pwc-question-preview-group space-y-2">
            <h4 class="font-semibold">{{ $group['title'] }}</h4>
            <ol class="list-decimal space-y-1 ps-5 text-sm">
                @foreach ($group['questions'] as $question)
                    <li>
                        {{ $question['text'] }}
                        <span class="text-gray-500">({{ $question['type'] === 'rating' ? 'Rating' : 'Written answer' }}{{ $question['required'] ? '' : ', optional' }})</span>
                    </li>
                @endforeach
            </ol>
        </section>
    @endforeach
</div>
