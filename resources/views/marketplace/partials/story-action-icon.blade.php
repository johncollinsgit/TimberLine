<svg class="story-action-icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($actionIcon)
        @case('like')<path d="M20.3 5.5a5.5 5.5 0 0 0-7.8 0l-.5.6-.5-.6a5.5 5.5 0 0 0-7.8 7.8L12 21l8.3-7.7a5.5 5.5 0 0 0 0-7.8Z"/>@break
        @case('comment')<path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5Z"/>@break
        @case('share')<path d="m14 3 7 7-7 7v-4c-5 0-8 2-11 6 0-7 4-12 11-12V3Z"/>@break
    @endswitch
</svg>
