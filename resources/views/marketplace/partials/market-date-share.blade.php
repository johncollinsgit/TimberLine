@include('marketplace.partials.share-preview', ['share' => [
    'title' => $sharedDate->name,
    'description' => $sharedDate->hasCancellationNotice ? 'This market date has been cancelled.' : implode(' · ', array_filter([
        $sharedDate->dateLabel(), $sharedDate->address, $sharedDate->description,
    ])),
    'url' => route('marketplace.public.markets.show', $sharedDate->slug),
    'images' => [$shareCover['src'] ?? null], 'imageAlt' => ($shareCover['alt'] ?? null) ?: $sharedDate->name,
]])
