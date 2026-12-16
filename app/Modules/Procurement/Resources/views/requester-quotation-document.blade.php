<div id="seller-quotation-{{ $quotation->id }}" class="space-y-3">
    @if ($url === null)
        <p class="text-sm text-gray-500 dark:text-gray-400">No seller file attached to this quotation.</p>
    @else
        <x-filament::button tag="a" :href="$url" target="_blank" rel="noopener" icon="heroicon-o-arrow-top-right-on-square">
            {{ $isPdf ? 'Open quotation PDF' : 'Open quotation image' }}
        </x-filament::button>

        @if ($isPdf)
            <details>
                <summary class="cursor-pointer text-sm font-medium">Preview PDF</summary>

                <iframe
                    src="{{ $url }}"
                    title="Quotation {{ $quotation->reference }} PDF preview"
                    loading="lazy"
                    style="width: 100%; height: 28rem; border: 1px solid #d1d5db;"
                ></iframe>
            </details>
        @else
            <a href="{{ $url }}" target="_blank" rel="noopener" class="block">
                <img
                    src="{{ $url }}"
                    alt="Seller quotation {{ $quotation->reference }}"
                    loading="lazy"
                    style="max-width: 100%; max-height: 22rem; object-fit: contain;"
                >
            </a>
        @endif
    @endif
</div>
