<ul class="space-y-3 text-sm">
    @foreach ($contacts as $contact)
        <li class="rounded-lg border border-gray-200 p-3 dark:border-white/10">
            <p class="font-semibold">
                {{ $contact->created_at->format('d/m/Y H:i') }} · {{ $contact->channel->getLabel() }} · {{ $contact->outcome->getLabel() }}
            </p>
            @if ($contact->notes)
                <p class="whitespace-pre-line">{{ $contact->notes }}</p>
            @endif
            <p class="text-gray-500 dark:text-gray-400">
                {{ $contact->user?->name ?? 'Sistema' }}{{ $contact->next_contact_at ? ' · retornar em '.$contact->next_contact_at->format('d/m/Y') : '' }}
            </p>
        </li>
    @endforeach
</ul>
