import "../css/workspace-theme-picker.css";

// Use a custom element so each new signed-in shell, including wire:navigate,
// picks up its own account and preferences without global event listeners.
class WorkspaceThemePicker extends HTMLElement {
  connectedCallback() {
    const panel = this.querySelector("[popover]");
    if (!panel) return;
    this.message = this.querySelector('[role="status"]');
    this.storageKey = "everbranch:workspace-theme:" + this.dataset.account;
    let local;
    try { local = localStorage.getItem(this.storageKey); } catch { /* Storage may be disabled. */ }
    const inputs = [...this.querySelectorAll("input")];
    const selected = inputs.find((item) => item.value === local)
      ?? inputs.find((item) => item.value === this.dataset.selected);
    if (selected) {
      selected.checked = true;
      document.documentElement.dataset.ebDesign = selected.value;
      if (selected.value === local) this.message.textContent = "Saved in this browser only.";
    }
    panel.onbeforetoggle = (event) => {
      if (event.newState !== "open") return;
      const rect = this.querySelector("button").getBoundingClientRect();
      panel.style.setProperty("--trigger-edge", `${innerWidth - rect.right}px`);
    };
    panel.ontoggle = (event) => {
      if (event.newState === "open") panel.querySelector("input:checked")?.focus();
    };
    this.onchange = ({target}) => {
      if (!inputs.includes(target)) return;
      document.documentElement.dataset.ebDesign = target.value;
      this.pending = target.value;
      this.save();
    };
  }

  // Serialise quick changes so an older response cannot replace a newer choice.
  async save() {
    if (this.saving) return;
    this.saving = true;
    this.message.textContent = "Saving your theme…";
    while (this.pending) {
      const theme = this.pending;
      this.pending = null;
      try {
        const response = await fetch(this.dataset.endpoint, {
          method: "POST", mode: "same-origin", keepalive: true,
          headers: {
            "Content-Type": "application/json", Accept: "application/json",
            "X-CSRF-TOKEN": document.querySelector('meta[name="csrf-token"]').content,
          },
          body: JSON.stringify({ theme, appearance_only: true }),
        });
        const receipt = response.ok && await response.json();
        if (!receipt?.ok || receipt.theme !== theme) throw new Error("Theme save was not confirmed");
        this.dataset.selected = theme;
        try { localStorage.removeItem(this.storageKey); } catch { /* No browser override. */ }
        this.message.textContent = "Saved for your account.";
      } catch {
        // Some workspace contexts restrict preference writes. Keep this
        // browser's selection separate for each account on a shared machine.
        try {
          localStorage.setItem(this.storageKey, theme);
          this.message.textContent = "Saved in this browser only.";
        } catch {
          this.message.textContent = "Theme applied to this page only.";
        }
      }
    }
    this.saving = false;
  }
}

if (!customElements.get("workspace-theme-picker")) {
  customElements.define("workspace-theme-picker", WorkspaceThemePicker);
}
