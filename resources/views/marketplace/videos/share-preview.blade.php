@php
    $publicPoster = $sharedVideo->youtubeFilm() || ($sharedVideo->render_path && Storage::disk('marketplace_video')->exists($sharedVideo->render_path.'.jpg'));
@endphp
@include('marketplace.partials.share-preview', ['share' => [
    'title' => $sharedVideo->title, 'description' => filled($sharedVideo->description) ? $sharedVideo->description : 'Watch '.$sharedVideo->maker->name.'.',
    'url' => route('marketplace.public.watch.show', $sharedVideo->id),
    'images' => $publicPoster ? [route('marketplace.public.watch.poster', $sharedVideo->id)] : [],
]])
