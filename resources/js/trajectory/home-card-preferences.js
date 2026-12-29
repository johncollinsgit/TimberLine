/** Only display choices are stored on the device; account and budget data stay on the server. */
export function homeCardPreferences(viewerId, spaceId, storage) {
  const key = viewerId && spaceId ? `trajectory:home-cards:v1:${viewerId}:${spaceId}` : null;
  const clean = value => Array.isArray(value)
    ? [...new Set(value.filter(item => typeof item === 'string' && item.length <= 256))].slice(0, 500)
    : null;
  return {
    read() {
      if (!key) return null;
      try { return clean(JSON.parse(storage?.getItem(key) ?? 'null')); }
      catch { return null; }
    },
    save(value) {
      if (!key || !storage) return false;
      try {
        if (value === null) storage.removeItem(key);
        else storage.setItem(key, JSON.stringify(clean(value)));
        return true;
      } catch { return false; }
    },
  };
}
