const lookupDelay = 65;
const cacheLifetime = 30_000;

function actionLink(url, label, company) {
  const link = document.createElement("a");
  link.href = url;
  link.textContent = label;
  link.setAttribute("aria-label", label === "Manage" ? `Manage ${company}` : `Open console for ${company}`);
  return link;
}

function companyRow(match) {
  const row = document.createElement("div");
  row.className = "ws-picker-row";
  const name = document.createElement("strong");
  name.textContent = match.name;
  const actions = document.createElement("div");
  actions.className = "ws-picker-actions";
  if (match.console) actions.append(actionLink(match.console, "Open console", match.name));
  actions.append(actionLink(match.manage, "Manage", match.name));
  row.append(name, actions);
  return row;
}

class WorkspacePicker extends HTMLElement {
  connectedCallback() {
    this.input = this.querySelector('input[type="search"]');
    this.form = this.querySelector("form");
    this.panel = this.querySelector(".ws-picker-panel");
    this.directory = this.querySelector(".ws-picker-directory");
    this.shortcuts = this.querySelector("[data-shortcuts]");
    this.matches = this.querySelector("[data-matches]");
    this.status = this.querySelector("[data-status]");
    this.cache = new Map();
    this.listeners = new AbortController();
    const options = { signal: this.listeners.signal };

    this.input.addEventListener("focus", () => {
      if (this.restoringFocus) return;
      const rail = this.closest("[data-flux-sidebar-collapsed-desktop]");
      rail?.querySelector("#mf-sidebar-collapse-toggle")?.click();
      this.update();
    }, options);
    this.input.addEventListener("click", () => {
      if (!this.panel.matches(":popover-open") && !this.input.value) this.update();
    }, options);
    this.input.addEventListener("input", () => this.update(), options);
    this.addEventListener("keydown", event => this.navigate(event), options);
    // On touch WebKit the search field blurs before a tapped link receives its click.
    document.addEventListener("focusin", event => {
      if (!this.contains(event.target)) this.close();
    }, options);
    document.addEventListener("pointerdown", event => {
      if (!this.contains(event.target)) this.close();
    }, options);
    this.observer = new ResizeObserver(() => this.positionPanel());
    this.observer.observe(this.input);
    window.addEventListener("scroll", () => this.positionPanel(), { ...options, capture: true, passive: true });
    window.visualViewport?.addEventListener("resize", () => this.positionPanel(), options);
    if (this.input === document.activeElement) this.update();
  }

  disconnectedCallback() {
    this.cancel();
    this.observer?.disconnect();
    this.listeners?.abort();
  }

  cancel() {
    clearTimeout(this.timer);
    this.request?.abort();
  }

  close() {
    this.panel.hidePopover();
    // The directory keeps filtering if the user tabs away while typing.
    if (!document.querySelector("[data-directory-results]")) this.cancel();
  }

  positionPanel() {
    if (!this.panel.matches(":popover-open")) return;
    const anchor = this.form.getBoundingClientRect();
    if (!anchor.width) {
      this.close();
      return;
    }
    const viewport = window.visualViewport;
    const width = Math.min(Math.max(anchor.width, 382), document.documentElement.clientWidth - 16);
    this.panel.style.width = `${width}px`;
    this.panel.style.left = `${Math.max(8, Math.min(anchor.left, document.documentElement.clientWidth - width - 8))}px`;
    this.panel.style.top = `${anchor.bottom + 4}px`;
    this.panel.style.maxHeight = `${Math.max(80, (viewport ? viewport.height + viewport.offsetTop : innerHeight) - anchor.bottom - 12)}px`;
  }

  update(directoryInput = null) {
    this.cancel();
    const term = (directoryInput ?? this.input).value.trim();
    const directoryResults = document.querySelector("[data-directory-results]");
    const filter = document.querySelector("[data-directory-filter]");
    const url = new URL(filter?.action ?? this.form.action);
    if (term) url.searchParams.set("q", term);
    if (directoryResults) {
      if (filter.elements.onboarding_filter.value !== "all") {
        url.searchParams.set("onboarding_filter", filter.elements.onboarding_filter.value);
      }
      if (!directoryInput) filter.elements.q.value = this.input.value;
      document.querySelectorAll('workspace-picker input[name="q"]').forEach(input => {
        if (input !== (directoryInput ?? this.input)) input.value = (directoryInput ?? this.input).value;
      });
      // Keep the filter links in step with the query even during a pending search.
      for (const tab of filter.closest(".ws-directory").querySelectorAll("[data-directory-tab]")) {
        const href = new URL(tab.href);
        if (term) href.searchParams.set("q", term);
        else href.searchParams.delete("q");
        tab.href = href.href;
      }
      const previousSearch = new URL(location.href).searchParams.get("q") || "";
      if (term !== previousSearch || directoryResults.getAttribute("aria-busy") === "true") {
        directoryResults.setAttribute("aria-busy", "true");
        this.schedule(signal => this.updateDirectory(url, directoryResults, signal));
      }
    }
    if (directoryInput) return;
    this.directory.href = url.href;
    this.directory.textContent = term ? "See all matches" : "All workspaces";
    this.matches.replaceChildren();
    this.status.textContent = "";
    this.querySelector("[data-match-count]").textContent = "";
    this.shortcuts.hidden = Boolean(term);
    this.matches.hidden = !term;
    if (directoryResults && term) {
      this.panel.hidePopover();
      return;
    }
    if (!this.panel.matches(":popover-open")) this.panel.showPopover();
    this.positionPanel();
    if (!term) return;

    const key = term.toLocaleLowerCase();
    const cached = this.cache.get(key);
    if (cached && performance.now() - cached.time < cacheLifetime) {
      this.renderMatches(cached.rows, key);
      return;
    }
    // Narrow an already visible set instantly while the server ranks all companies.
    const previous = this.lastMatches;
    const localRows = previous && key.startsWith(previous.term)
      ? previous.rows.filter(row => [row.name, row.slug].some(value => value.toLocaleLowerCase().includes(key)))
      : [];
    if (localRows.length) {
      this.matches.replaceChildren(...localRows.map(companyRow));
    } else {
      this.status.textContent = "Searching…";
    }
    this.schedule(async signal => {
      const endpoint = new URL(this.dataset.endpoint, location.origin);
      endpoint.searchParams.set("q", term);
      const response = await fetch(endpoint, { headers: { Accept: "application/json" }, signal });
      if (!response.ok) throw new Error("Search unavailable");
      const { matches } = await response.json();
      if (signal.aborted) return;
      if (this.cache.size >= 32) this.cache.delete(this.cache.keys().next().value);
      this.cache.set(key, { time: performance.now(), rows: matches });
      this.renderMatches(matches, key);
    });
  }

  schedule(work) {
    const request = new AbortController();
    this.request = request;
    this.timer = setTimeout(async () => {
      try {
        await work(request.signal);
      } catch (error) {
        if (request.signal.aborted) return;
        const results = document.querySelector("[data-directory-results]");
        if (results) {
          results.removeAttribute("aria-busy");
          const status = results.querySelector('[role="status"]');
          if (status) {
            status.classList.remove("sr-only");
            status.textContent = "Search unavailable. Press Enter to reload these results.";
          }
        } else {
          this.status.textContent = "Search unavailable. Open the directory to continue.";
        }
      }
    }, lookupDelay);
  }

  renderMatches(rows, term) {
    this.lastMatches = { rows, term };
    this.matches.replaceChildren(...rows.map(companyRow));
    this.status.textContent = rows.length ? "" : "No matching workspaces.";
    this.querySelector("[data-match-count]").textContent = rows.length
      ? `Showing ${rows.length} workspace ${rows.length === 1 ? "match" : "matches"}.` : "";
  }

  async updateDirectory(url, container, signal) {
    const response = await fetch(url, { headers: { "X-Workspace-Results": "1" }, signal });
    if (!response.ok || response.redirected) throw new Error("Directory unavailable");
    const doc = new DOMParser().parseFromString(await response.text(), "text/html");
    const result = doc.querySelector("[data-workspace-results-fragment]");
    if (!result) throw new Error("Directory unavailable");
    if (signal.aborted || !container.isConnected || document.querySelector("[data-directory-filter]").elements.q.value.trim() !== (url.searchParams.get("q") || "")) return;
    container.replaceChildren(result);
    container.removeAttribute("aria-busy");
    document.querySelector("[data-clear-filters]").hidden = !url.search;
    history.replaceState(history.state, "", url);
  }

  navigate(event) {
    if (!this.panel.matches(":popover-open")) return;
    if (event.key === "Escape") {
      event.preventDefault();
      this.close();
      this.restoringFocus = true;
      this.input.focus();
      this.restoringFocus = false;
      return;
    }
    const links = [...this.panel.querySelectorAll("a[href]")].filter(a => a.getClientRects().length);
    if (event.key === "Enter" && event.target === this.input && this.input.value.trim() && this.matches.childElementCount) {
      event.preventDefault();
      links[0].click();
    } else if (event.key === "ArrowDown" || event.key === "ArrowUp") {
      event.preventDefault();
      const index = links.indexOf(document.activeElement);
      const next = event.key === "ArrowDown" ? (index + 1) % links.length : (index <= 0 ? links.length - 1 : index - 1);
      links[next]?.focus();
    }
  }
}

export function mountWorkspacePicker() {
  if (customElements.get("workspace-picker")) return;
  customElements.define("workspace-picker", WorkspacePicker);
  document.addEventListener("keydown", event => {
    if (event.key !== "/" || event.defaultPrevented || event.metaKey || event.ctrlKey || event.altKey || event.isComposing) return;
    if (event.target.closest('input:not([type="radio"], [type="checkbox"]), textarea, select, [contenteditable]') || document.querySelector("dialog[open], :popover-open")) return;
    const field = document.querySelector('[data-directory-filter] input[name="q"]');
    if (!field) return;
    event.preventDefault();
    field.focus();
    field.select();
  });
  // Reuse the same cancellable server search for the local field and the sidebar.
  document.addEventListener("input", event => {
    if (!event.target.matches('[data-directory-filter] input[name="q"]')) return;
    const pickers = [...document.querySelectorAll("workspace-picker")];
    (pickers.find(picker => picker.getClientRects().length) ?? pickers[0])?.update(event.target);
  });
  document.addEventListener("click", event => {
    const entry = event.target.closest("[data-focus-workspace-search]");
    if (!entry) return;
    const field = document.querySelector('[data-directory-filter] input[name="q"]')
      ?? [...document.querySelectorAll('workspace-picker input[type="search"]')].find(input => input.getClientRects().length);
    if (!field) return;
    event.preventDefault();
    const sidebar = entry.closest("#app-sidebar");
    if (sidebar?.matches("[data-flux-sidebar-on-mobile]:not([data-flux-sidebar-collapsed-mobile])")) {
      document.dispatchEvent(new CustomEvent("flux-sidebar-toggle"));
    }
    requestAnimationFrame(() => { field.focus(); field.select(); });
  });
}
