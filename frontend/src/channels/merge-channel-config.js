import isEqual from 'lodash/isEqual';
import {deepCopy} from '@/common/utils';

export function mergeChannelConfig(before, edited, incoming) {
  const merged = deepCopy(incoming);
  const keys = new Set([...Object.keys(before), ...Object.keys(edited), ...Object.keys(incoming)]);
  for (const key of keys) {
    const had = Object.hasOwn(before, key);
    const hasEdit = Object.hasOwn(edited, key);
    const hasIncoming = Object.hasOwn(incoming, key);
    const editedChanged = had !== hasEdit || !isEqual(before[key], edited[key]);
    const incomingChanged = had !== hasIncoming || !isEqual(before[key], incoming[key]);
    if (editedChanged && incomingChanged && (hasEdit !== hasIncoming || !isEqual(edited[key], incoming[key]))) {
      return undefined;
    }
    if (editedChanged) {
      if (hasEdit) {
        merged[key] = deepCopy(edited[key]);
      } else {
        delete merged[key];
      }
    }
  }
  return merged;
}
