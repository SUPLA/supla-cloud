import {api} from '@/api/api';

const endpoint = 'resource-access';

export const suplanResourceAccessApi = {
  async list({deviceId} = {}) {
    const params = new URLSearchParams();
    if (deviceId !== undefined && deviceId !== null) {
      params.set('deviceId', String(deviceId));
    }
    const query = params.toString();
    const {body} = await api.get(query ? `${endpoint}?${query}` : endpoint);
    return body;
  },

  async act(action, entry) {
    return api.post(`${endpoint}/${encodeURIComponent(entry.id)}/${action}`, {
      expectedStatus: entry.status,
      permissions: entry.permissions,
      revision: entry.revision,
    });
  },
};
