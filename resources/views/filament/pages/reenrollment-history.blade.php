<ul class="lm-stack lm-stack--tight">
    @foreach ($contacts as $contact)
        <li class="lm-card lm-card--soft">
            <p class="lm-strong">
                {{ $contact->created_at->format('d/m/Y H:i') }} · {{ $contact->channel->getLabel() }} · {{ $contact->outcome->getLabel() }}
            </p>
            @if ($contact->notes)
                <p class="lm-pre">{{ $contact->notes }}</p>
            @endif
            <p class="lm-muted">
                {{ $contact->user?->name ?? 'Sistema' }}{{ $contact->next_contact_at ? ' · retornar em '.$contact->next_contact_at->format('d/m/Y') : '' }}
            </p>
        </li>
    @endforeach
</ul>
