import assert from 'node:assert/strict';
import {test} from 'node:test';
import {homeCardPreferences} from '../../resources/js/trajectory/home-card-preferences.js';

test('Home card choices stay separate by household and verified viewer', () => {
  const local = new Map();
  const storage = {
    getItem:key=>local.get(key),
    setItem:(key,value)=>local.set(key,value),
    removeItem:key=>local.delete(key),
  };
  const preferences=homeCardPreferences('alice',21,storage);
  assert.equal(preferences.read(),null);
  assert.equal(preferences.save(['budget:groceries','budget:groceries','season:holiday']),true);
  assert.deepEqual(preferences.read(),['budget:groceries','season:holiday']);
  assert.equal(homeCardPreferences('alice',22,storage).read(),null);
  assert.equal(homeCardPreferences('bob',21,storage).read(),null);
  preferences.save([]);
  assert.deepEqual(preferences.read(),[]);
  preferences.save(null);
  assert.equal(preferences.read(),null);
});
