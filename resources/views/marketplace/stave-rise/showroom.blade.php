<dialog class="sr-viewer" aria-label="Stave & Rise showroom">
    <div class="sr-bar">
        <span>Stave &amp; Rise</span>
        @if(count($pieces) > 1)
            <div class="sr-pages">
                <button type="button" data-step="-1" aria-label="Previous piece">@include('marketplace.stave-rise.icon', ['icon' => 'previous'])</button>
                <span aria-live="polite"></span>
                <button type="button" data-step="1" aria-label="Next piece">@include('marketplace.stave-rise.icon', ['icon' => 'next'])</button>
            </div>
        @endif
        <button type="button" data-close aria-label="Close showroom" autofocus>@include('marketplace.stave-rise.icon', ['icon' => 'close'])</button>
    </div>
    <div class="sr-workspace">
        <div class="sr-visual">
            <div class="sr-room">
                <img class="sr-room-image" alt="" draggable="false">
                <div class="sr-furniture" tabindex="0" role="img" aria-describedby="sr-move">
                    <div class="sr-fallback"></div>
                    <div class="sr-motion" hidden></div>
                </div>
                <div class="sr-room-head">
                    <div class="sr-room-menu">
                        <select aria-label="Room">
                            <option value="oak">Oak lounge</option>
                            <option value="cellar">Wine cellar</option>
                            <option value="doors">Cellar doors</option>
                        </select>
                        @include('marketplace.stave-rise.icon', ['icon' => 'next'])
                    </div>
                    <div class="sr-scale">
                        <button type="button" data-zoom="-1" aria-label="Make piece smaller">@include('marketplace.stave-rise.icon', ['icon' => 'minus'])</button>
                        <button type="button" data-zoom="1" aria-label="Make piece larger">@include('marketplace.stave-rise.icon', ['icon' => 'plus'])</button>
                    </div>
                </div>
                <div class="sr-room-foot">
                    <button type="button" data-angle>@include('marketplace.stave-rise.icon', ['icon' => 'turn']) <span>Side view</span></button>
                    <button type="button" data-reset>@include('marketplace.stave-rise.icon', ['icon' => 'reset']) Reset</button>
                </div>
            </div>
            <div class="sr-height">
                <button type="button" data-lift>@include('marketplace.stave-rise.icon', ['icon' => 'down']) <span>Lower</span></button>
                <label>
                    <span>Lift height <output for="sr-lift">Raised</output></span>
                    <input id="sr-lift" type="range" min="0" max="8" step="1" value="8" aria-label="Lift height">
                </label>
            </div>
            <p class="sr-message" role="status" hidden></p>
        </div>
        <div class="sr-panel">
            <div class="sr-selection"></div>
            <div class="sr-personal">
                <label class="sr-photo">
                    @include('marketplace.stave-rise.icon', ['icon' => 'photo'])
                    <span>See it in your room</span>
                    <input type="file" accept="image/jpeg,image/png,image/webp">
                </label>
                <button type="button" data-remove hidden>Remove photo</button>
                <p id="sr-move">Drag the piece or use the arrow keys to place it. Room photos stay on your device.</p>
            </div>
        </div>
    </div>
</dialog>
