import {describe, expect, it, vi} from 'vitest';
import {suplanResourceAccessApi} from '@/api/suplan-resource-access-api';
import {api} from '@/api/api';

vi.mock('@/api/api', () => ({api: {get: vi.fn(), post: vi.fn()}}));

describe('resource access API', () => {
  it('requests the entire list, optionally scoped to a device', async () => {
    api.get.mockResolvedValue({body: {items: []}});
    await suplanResourceAccessApi.list();
    await suplanResourceAccessApi.list({deviceId: 30});
    expect(api.get).toHaveBeenNthCalledWith(1, 'resource-access');
    expect(api.get).toHaveBeenNthCalledWith(2, 'resource-access?deviceId=30');
  });

  it('sends the canonical permission names unchanged with a decision', async () => {
    const permissions = ['READ', 'CONTROL'];
    const entry = {id: 'request-1', status: 'PENDING', permissions, revision: 3};

    await suplanResourceAccessApi.act('approve', entry);

    expect(api.post).toHaveBeenCalledWith('resource-access/request-1/approve', {
      expectedStatus: 'PENDING',
      permissions,
      revision: 3,
    });
  });
});
