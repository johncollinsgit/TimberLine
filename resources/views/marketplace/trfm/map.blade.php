@include('marketplace.trfm.map-style')
<section class="trfm-map" data-trmap aria-labelledby="tm-title">
    <div class="tm-heading">
        <div>
            <h2 id="tm-title" data-tm="title">Booth map</h2>
            <span class="tm-muted" data-tm="summary"></span>
        </div>
        <div class="tm-actions">
            <button type="button" data-tm="print">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 17H2V8h20v9h-3M6 8V3h12v5M6 14h12v7H6zM18 11h1"/></svg>Print
            </button>
            <button type="button" class="tm-primary" data-tm="wizard">
                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m2 5 7-2 6 3 7-2v15l-7 2-6-3-7 2zM9 3v15m6-12v15"/></svg>Map wizard
            </button>
        </div>
    </div>
    <div class="tm-desk">
        <div class="tm-work">
            <div class="tm-toolbar">
                <div class="tm-group">
                    <button type="button" data-tm="minus" aria-label="Zoom out" title="Zoom out">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14"/></svg>
                    </button>
                    <button type="button" data-tm="fit" aria-label="Fit map to width" title="Fit map to width">Fit</button>
                    <button type="button" data-tm="plus" aria-label="Zoom in" title="Zoom in">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h14m-7-7v14"/></svg>
                    </button>
                </div>
                <div class="tm-group">
                    <button type="button" data-tm="undo" aria-label="Undo map change" title="Undo">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 5 3 11l6 6M3 11h10q8 0 8 8"/></svg>
                    </button>
                    <button type="button" data-tm="redo" aria-label="Redo map change" title="Redo">
                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="m15 5 6 6-6 6m6-6H11q-8 0-8 8"/></svg>
                    </button>
                </div>
                <button type="button" data-tm="add" class="tm-add">+ Booth</button>
            </div>
            <div class="tm-viewport" data-tm="viewport" role="region" aria-label="Booth layout" tabindex="0">
                <div class="tm-stage" data-tm="stage">
                    {{-- The paths follow the pavilion and perimeter diagram. All booth labels are editable HTML. --}}
                    <svg class="tm-park" viewBox="0 0 850 903" aria-hidden="true">
                        <defs>
                            <pattern id="tm-parking" width="27" height="100" patternUnits="userSpaceOnUse">
                                <path d="M1 0v100" stroke="#fcfbf3" stroke-width="2.5"/>
                            </pattern>
                            <pattern id="tm-lines" width="103" height="24" patternUnits="userSpaceOnUse">
                                <path d="M0 1h103" stroke="#faf9ef" stroke-width="2.5"/>
                            </pattern>
                            <g id="tm-tree">
                                <circle cx="5" cy="7" r="40" fill="#143f2626"/>
                                <circle r="40" fill="#84a86b" stroke="#688f58" stroke-width="2"/>
                                <path fill="#a1bd7c" d="M-31 11Q-40-28-2-36Q24-38 31-12Q6-14-5 12Q-19 27-31 11"/>
                                <path d="m-4-17 2 31m0-12 15-15M-3 7l-17-15" stroke="#507e5280" fill="none" stroke-linecap="round" stroke-width="2.5"/>
                            </g>
                        </defs>
                        <rect width="850" height="903" fill="#dce8cb"/>
                        <g transform="rotate(-26.565 374 555)">
                            <path d="M-20 356H1020M574 237V935H620M0 980H775M375 710q0 45 36 45h42" stroke="#fff9ea" fill="none" stroke-width="25"/>
                            <g fill="#bfcabf">
                                <path d="M-10 162H962v119H-10zM-55 661H230v65H-55zM153 458h73v254h-73zM514 445h54v275h-54z"/>
                                <path d="M235 154V719Q235 825 332 825H437Q510 825 510 720V154M316 822q-75 0-127 91l-76 134" stroke="#bfcabf" stroke-width="79" fill="none"/>
                            </g>
                            <path d="M-10 177h159v104H-10zM293 213h157v68H293zM570 212h390v69H570z" fill="url(#tm-parking)"/>
                            <path d="M153 458h54v254h-54zM514 445h54v275h-54z" fill="url(#tm-lines)"/>
                            <path d="M274 454h198v269H274z" fill="#fff7e6"/>
                            <path d="M277 454h192v267H277z" fill="url(#tm-lines)"/>
                            <path d="M341 451l33-15 37 15v263h-70z" fill="#385e4d" stroke="#fffaf0" stroke-width="4"/>
                            <path d="M375 438l34 14v260h-34z" fill="#244936"/>
                            <g stroke="#fcfaf0" stroke-width="5" stroke-linecap="round" stroke-linejoin="round" fill="none">
                                <path d="M241 581v-64m-10 10 10-10 10 10M496 474v64m-10-10 10 10 10-10M365 824h-24m10-10-10 10 10 10"/>
                            </g>
                            <path d="M391 872h104v88H391z" fill="#729686" stroke="#567e6c" stroke-width="3"/>
                            <path d="M391 897h104v22H391z" fill="#5a806f"/>
                            <g transform="scale(.45)">
                                @foreach ([[136,288],[291,284],[454,279],[610,289],[765,294],[98,434],[636,436],[669,465],[676,704],[691,648],[620,874],[327,914],[73,762],[143,736],[115,541],[136,526],[945,794]] as [$treeX, $treeY])
                                    <use href="#tm-tree" x="{{ $treeX / .45 }}" y="{{ $treeY / .45 }}"/>
                                @endforeach
                            </g>
                            <g text-anchor="middle" fill="#3b5b4c" font-size="20" font-weight="600">
                                <text x="742" y="199" letter-spacing="3">PARKING</text>
                                <text transform="translate(382 582) rotate(-90)" letter-spacing="3" fill="#fffaf0">PAVILION</text>
                                <text x="697" y="631" font-size="22">Festival lawn</text>
                                <text x="443" y="914" fill="white" font-size="16">Tables</text>
                            </g>
                        </g>
                        <g fill="#fffdf4" stroke="#adc3a5" stroke-width="2">
                            <rect x="22" y="22" width="235" height="83" rx="13"/>
                        </g>
                        <g fill="#325141">
                            <text x="40" y="55" font-size="25" font-weight="700">Trailblazer Park</text>
                            <text x="40" y="84" font-size="18">Travelers Rest, SC</text>
                        </g>
                    </svg>
                    <div class="tm-places">
                        @foreach ($landmarks as $landmark)
                            <span style="left:{{ (float) $landmark['x'] }}%;top:{{ (float) $landmark['y'] }}%">{{ $landmark['id'] }}</span>
                        @endforeach
                    </div>
                    <div class="tm-pins" data-tm="pins"></div>
                </div>
            </div>
            <div class="tm-key">
                <span>Assigned</span><span>Open</span><span>Selected</span>
            </div>
            <div class="tm-landmarks" data-tm="legend">
                @foreach ($landmarks as $landmark)
                    <span><b>{{ $landmark['id'] }}</b> {{ $landmark['name'] }}</span>
                @endforeach
            </div>
        </div>
        <div class="tm-sidebar">
            <div class="tm-selection">
                <div class="tm-heading">
                    <h3 data-tm="number">Select a booth</h3>
                    <span class="tm-zone" data-tm="zone"></span>
                </div>
                <strong data-tm="current"></strong>
                <span class="tm-muted" data-tm="note"></span>
                <div class="tm-actions" data-tm="tools">
                    <button type="button" class="tm-primary" data-tm="edit">Edit booth</button>
                    <button type="button" data-tm="move" aria-pressed="false">Move</button>
                    <button type="button" class="tm-danger" data-tm="delete">Delete</button>
                </div>
            </div>
            <div class="tm-directory">
                <h3>Find a booth</h3>
                <input type="search" data-tm="search" aria-label="Find booth or vendor" placeholder="Number or vendor name">
                <select data-tm="filter" aria-label="Filter booth list">
                    <option value="all">All booths</option>
                    <option value="open">Open booths</option>
                    <option value="unplaced">Unassigned vendors</option>
                </select>
                <div class="tm-list" data-tm="list"></div>
            </div>
        </div>
    </div>
    <div class="tm-footer">
        <span data-tm="status" role="status"></span>
        <button type="button" data-tm="reset">Reset map</button>
    </div>
    <dialog data-tm="editor" aria-labelledby="tm-edit-title">
        <form data-tm="form">
            <h3 id="tm-edit-title" data-tm="editTitle">Edit booth</h3>
            <label>Booth number
                <input type="text" data-tm="id" autocomplete="off" required maxlength="8" placeholder="A1">
            </label>
            <label>Section
                <input type="text" data-tm="section" required maxlength="32" list="tm-zones">
                <datalist id="tm-zones" data-tm="zones"></datalist>
            </label>
            <label class="tm-check">
                <input type="checkbox" data-tm="tent"> Requires a white tent and table
            </label>
            <label>Vendor
                <select data-tm="vendor"></select>
            </label>
            <span data-tm="change" class="tm-message" role="status"></span>
            <div class="tm-actions">
                <button type="button" data-tm="cancelEdit">Cancel</button>
                <button type="submit" class="tm-primary" data-tm="save">Save changes</button>
            </div>
        </form>
    </dialog>
    <dialog data-tm="confirm" aria-labelledby="tm-question">
        <h3 id="tm-question" data-tm="question"></h3>
        <p data-tm="detail"></p>
        <div class="tm-actions">
            <button type="button" data-tm="cancelConfirm" autofocus>Cancel</button>
            <button type="button" data-tm="accept" class="tm-danger"></button>
        </div>
    </dialog>
    <dialog data-tm="builder" aria-labelledby="tm-step">
        <form data-tm="build">
            <span class="tm-muted" data-tm="progress"></span>
            <h3 id="tm-step" data-tm="step"></h3>
            <div data-tm="page1" class="tm-step">
                <label class="tm-choice">
                    <input type="radio" name="tm-base" value="park" checked>
                    <span><b>Merry Market</b>Pavilion &amp; Perimeter · 42 booths</span>
                </label>
                <label class="tm-choice">
                    <input type="radio" name="tm-base" value="copy">
                    <span><b>Current map</b>Keep your booth numbers and positions</span>
                </label>
                <label class="tm-choice">
                    <input type="radio" name="tm-base" value="grid">
                    <span><b>Numbered rows</b>Choose the size and starting number</span>
                </label>
                <label class="tm-choice">
                    <input type="radio" name="tm-base" value="blank">
                    <span><b>Blank map</b>Add one booth at a time</span>
                </label>
            </div>
            <div data-tm="page2" class="tm-step" hidden>
                <label>Map name
                    <input type="text" data-tm="name" required maxlength="48" value="Pavilion &amp; Perimeter">
                </label>
                <label class="tm-check" data-tm="withVendors">
                    <input type="checkbox" data-tm="carry" checked> Keep vendor assignments
                </label>
                <div class="tm-fields" data-tm="gridFields">
                    <label>Rows<input type="number" data-tm="rows" required min="1" max="12" value="4"></label>
                    <label>Booths per row<input type="number" data-tm="cols" required min="1" max="12" value="6"></label>
                    <label>Prefix<input type="text" data-tm="prefix" maxlength="3" placeholder="A"></label>
                    <label>First number<input type="number" data-tm="start" required min="1" max="9999" value="1"></label>
                </div>
                <span class="tm-muted" data-tm="tip"></span>
            </div>
            <div data-tm="page3" class="tm-step" hidden>
                <strong data-tm="reviewName"></strong>
                <span class="tm-muted" data-tm="counts"></span>
                <div class="tm-preview" data-tm="preview" aria-hidden="true"></div>
                <span class="tm-muted">This replaces your map in this tab. Use Undo to bring it back.</span>
            </div>
            <div class="tm-actions">
                <button type="button" data-tm="close">Cancel</button>
                <button type="button" data-tm="back">Back</button>
                <button type="submit" data-tm="next" class="tm-primary">Next</button>
            </div>
        </form>
    </dialog>
</section>
@include('marketplace.trfm.map-script')
