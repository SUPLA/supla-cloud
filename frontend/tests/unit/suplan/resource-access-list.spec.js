import {afterEach, describe, expect, it, vi} from 'vitest';
import {flushPromises, mount} from '@vue/test-utils';
import {readFileSync} from 'node:fs';
import {createTestingPinia} from '@pinia/testing';
import {createMemoryHistory, createRouter} from 'vue-router';
import {DateTime, Settings} from 'luxon';
import {useChannelsStore} from '@/stores/channels-store';
import ResourceAccessList from '@/suplan/resource-access-list.vue';

const manualEntry = {
  id: 'request-1',
  origin: 'MANUAL',
  status: 'PENDING',
  permissions: ['READ'],
  revision: 3,
  createdAt: '2026-03-08T10:00:00Z',
  source: {deviceId: 20, deviceName: 'Source device', deviceUrl: '/devices/20', channelId: 42, channelCaption: 'Thermometer', channelUrl: '/channels/42'},
  destination: {deviceId: 30, deviceName: 'Destination device', deviceUrl: '/devices/30'},
  actions: ['approve', 'reject', 'remove'],
};

function resourceAccessRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      {path: '/resource-access', name: 'resource-access', component: {render: () => null}},
      {path: '/:pathMatch(.*)*', name: 'fallback', component: {render: () => null}},
    ],
  });
}

function mountList(api, props = {}, translate = (key) => key, router = resourceAccessRouter()) {
  return mount(ResourceAccessList, {
    props: {api, ...props},
    global: {
      plugins: [createTestingPinia(), router],
      stubs: {RouterLink: true},
      directives: {title: () => {}},
      mocks: {$t: translate},
    },
  });
}

function deferred() {
  let resolve;
  const promise = new Promise((resolver) => {
    resolve = resolver;
  });
  return {promise, resolve};
}

describe('Resource access list', () => {
  const wrappers = [];

  afterEach(() => {
    wrappers.splice(0).forEach((wrapper) => wrapper.unmount());
  });

  it('shows the shared empty placeholder after an empty list loads', async () => {
    const request = deferred();
    const wrapper = mountList({list: vi.fn().mockReturnValue(request.promise)});
    wrappers.push(wrapper);
    await wrapper.vm.$nextTick();
    expect(wrapper.find('.empty-list-placeholder').exists()).toBe(false);
    request.resolve({items: []});
    await flushPromises();
    expect(wrapper.find('.empty-list-placeholder .empty').text()).toBe('Empty!');
    expect(wrapper.find('.empty-list-placeholder .pe-7s-paint-bucket').exists()).toBe(true);
    expect(wrapper.find('table').exists()).toBe(false);
    expect(wrapper.find('.pending-count').exists()).toBe(false);
  });

  it('shows manual and automatic entries together, with role links and status', async () => {
    const automatic = {
      ...manualEntry,
      id: 'automatic-1',
      origin: 'CONFIGURATION',
      status: 'ACCEPTED',
      actions: ['viewConfiguration'],
      configuration: {channelCaption: 'Thermometer setting', channelUrl: '/channels/43'},
    };
    const api = {list: vi.fn().mockResolvedValue({items: [manualEntry, automatic], nextCursor: null})};
    const wrapper = mountList(api);
    wrappers.push(wrapper);
    await flushPromises();

    expect(wrapper.find('#resource-access-request-1 td:nth-child(4)').text()).toBe('supLanAclOrigin_MANUAL');
    expect(wrapper.find('#resource-access-automatic-1 td:nth-child(4)').text()).toBe('supLanAclOrigin_CONFIGURATION');
    expect(wrapper.find('#resource-access-automatic-1 td:nth-child(5)').text()).toBe('supLanAclStatus_AUTOMATIC');
    expect(wrapper.find('#resource-access-automatic-1 td:nth-child(5) .label-success').exists()).toBe(true);
    expect(wrapper.find('#resource-access-request-1 td:nth-child(5)').text()).toBe('supLanAclStatus_PENDING');
    expect(wrapper.text()).toContain('Source device');
    expect(wrapper.text()).toContain('Destination device');
    expect(wrapper.find('#resource-access-request-1').exists()).toBe(true);
    const links = wrapper.findAll('router-link-stub');
    expect(links.map((link) => link.attributes('to'))).toEqual([
      '/channels/42',
      '/devices/20',
      '/devices/30',
      '/channels/42',
      '/devices/20',
      '/devices/30',
      '/channels/43',
    ]);
    expect(wrapper.text()).not.toContain('Open configuration');
    expect(wrapper.text()).toContain('Manage configuration');
    expect(wrapper.findAll('tbody tr')).toHaveLength(2);
  });

  it('formats both dates using the application locale and time zone', async () => {
    const previousLocale = Settings.defaultLocale;
    const previousZone = Settings.defaultZone;
    try {
      Settings.defaultLocale = 'pl';
      Settings.defaultZone = 'Europe/Warsaw';
      const entry = {...manualEntry, decidedAt: '2026-03-09T12:30:00Z'};
      const wrapper = mountList({list: vi.fn().mockResolvedValue({items: [entry]})});
      wrappers.push(wrapper);
      await flushPromises();

      const dates = wrapper.findAll('tbody time');
      expect(dates.map((date) => date.text())).toEqual(
        [entry.createdAt, entry.decidedAt].map((date) => DateTime.fromISO(date).toLocaleString(DateTime.DATETIME_SHORT))
      );
    } finally {
      Settings.defaultLocale = previousLocale;
      Settings.defaultZone = previousZone;
    }
  });

  it('displays channel names from the store without showing ACL IDs or sorting the API results', async () => {
    const another = {...manualEntry, id: 'request-2', source: {...manualEntry.source, channelId: 43, channelCaption: '', channelUrl: '/channels/43'}};
    const api = {list: vi.fn().mockResolvedValue({items: [manualEntry, another], nextCursor: null})};
    const wrapper = mountList(api);
    wrappers.push(wrapper);
    const channels = useChannelsStore();
    channels.all = {
      42: {id: 42, caption: 'Zulu sensor'},
      43: {id: 43, caption: 'Alpha sensor'},
    };
    await flushPromises();

    expect(wrapper.find('thead th').text()).toBe('Source');
    expect(wrapper.find('#resource-access-request-1 td router-link-stub[to="/channels/42"]').text()).toBe('Zulu sensor');
    expect(wrapper.find('#resource-access-request-1 td .small router-link-stub[to="/devices/20"]').text()).toBe('Source device');
    expect(wrapper.find('#resource-access-request-2 td router-link-stub[to="/channels/43"]').text()).toBe('Alpha sensor');
    expect(wrapper.text()).not.toContain('#request-1');
    expect(wrapper.find('thead th').attributes('aria-sort')).toBeUndefined();
    expect(wrapper.findAll('tbody tr').map((row) => row.attributes('id'))).toEqual(['resource-access-request-1', 'resource-access-request-2']);
    channels.all[42].caption = 'Updated sensor';
    await flushPromises();
    expect(wrapper.find('#resource-access-request-1 td router-link-stub[to="/channels/42"]').text()).toBe('Updated sensor');
  });

  it('uses the channel function when it has no caption and never falls back to its ID', async () => {
    const unnamed = {...manualEntry, source: {...manualEntry.source, channelCaption: ''}};
    const missing = {...unnamed, id: 'missing', source: {...unnamed.source, channelId: 99}};
    const api = {list: vi.fn().mockResolvedValue({items: [unnamed, missing], nextCursor: null})};
    const wrapper = mountList(api);
    wrappers.push(wrapper);
    useChannelsStore().all = {42: {id: 42, caption: '', function: {caption: 'Thermometer'}}};
    await flushPromises();

    expect(wrapper.find('#resource-access-request-1 td router-link-stub').text()).toBe('Thermometer');
    expect(wrapper.find('#resource-access-missing td router-link-stub').text()).toBe('—');
  });

  it('uses the rejected status translation key for a rejected manual entry', async () => {
    const api = {list: vi.fn().mockResolvedValue({items: [{...manualEntry, status: 'rejected'}], nextCursor: null})};
    const wrapper = mountList(api);
    wrappers.push(wrapper);
    await flushPromises();
    expect(wrapper.find('#resource-access-request-1 .label').text()).toBe('supLanAclStatus_REJECTED');
  });

  it.each([
    ['mainThermometerChannelId', 'Main thermometer'],
    ['auxThermometerChannelId', 'Aux thermometer'],
    ['binarySensorChannelId', 'Binary sensor'],
    ['masterThermostatChannelId', 'Master thermostat'],
    ['pumpSwitchChannelId', 'Pump switch'],
    ['heatOrColdSourceSwitchChannelId', 'Heat or cold source switch'],
    ['floodSensor:2', 'Flood sensor'],
    ['sensor:1', 'Level sensor'],
  ])('shows the configuration field for %s', async (key, label) => {
    const entry = {...manualEntry, origin: 'CONFIGURATION', configuration: {key}};
    const wrapper = mountList({list: vi.fn().mockResolvedValue({items: [entry], nextCursor: null})});
    wrappers.push(wrapper);
    await flushPromises();
    expect(wrapper.find('#resource-access-request-1 td:nth-child(4) .small').text()).toBe(label);
  });

  it('does not show an internal configuration key when it is unknown', async () => {
    const entry = {...manualEntry, origin: 'CONFIGURATION', configuration: {key: 'unknown:0'}};
    const wrapper = mountList({list: vi.fn().mockResolvedValue({items: [entry, {...manualEntry, id: 'manual'}], nextCursor: null})});
    wrappers.push(wrapper);
    await flushPromises();
    expect(wrapper.text()).not.toContain('unknown:0');
    expect(wrapper.findAll('td:nth-child(4) .small')).toHaveLength(0);
  });

  it('renders canonical permission names without deriving additional permissions', async () => {
    const api = {
      list: vi.fn().mockResolvedValue({
        items: [
          manualEntry,
          {...manualEntry, id: 'control', permissions: ['READ', 'CONTROL']},
          {...manualEntry, id: 'control-only', permissions: ['CONTROL']},
          {...manualEntry, id: 'action', permissions: ['ACTION']},
        ],
        nextCursor: null,
      }),
    };
    const wrapper = mountList(api);
    wrappers.push(wrapper);
    await flushPromises();

    expect(wrapper.find('#resource-access-request-1 td:nth-child(3)').text()).toBe('Requested: supLanAclPermissions_label_READ');
    expect(wrapper.find('#resource-access-control td:nth-child(3)').text()).toBe(
      'Requested: supLanAclPermissions_label_READ, supLanAclPermissions_label_CONTROL'
    );
    expect(wrapper.find('#resource-access-control-only td:nth-child(3)').text()).toBe('Requested: supLanAclPermissions_label_CONTROL');
    expect(wrapper.find('#resource-access-action td:nth-child(3)').text()).toBe('Requested: supLanAclPermissions_label_ACTION');
  });

  it('requires confirmation of the exact pending rights before approving them', async () => {
    const acceptedRead = {...manualEntry, id: 'accepted-read', status: 'ACCEPTED', permissions: ['READ'], actions: ['remove']};
    const controlRequest = {...manualEntry, id: 'pending-control', permissions: ['READ', 'CONTROL', 'ACTION']};
    const api = {
      list: vi.fn().mockResolvedValue({items: [acceptedRead, controlRequest], nextCursor: null}),
      act: vi.fn().mockResolvedValue({}),
    };
    const translations = {
      supLanAclPermissions_label_READ: 'Read',
      supLanAclPermissions_label_CONTROL: 'Operate',
      supLanAclPermissions_label_ACTION: 'Act',
      supLanAclPermissions_description_READ: 'Read resource data.',
      supLanAclPermissions_description_CONTROL: 'Change resource settings.',
      supLanAclPermissions_description_ACTION: 'Trigger resource actions.',
      'Control includes read access.': 'Control also grants read access.',
    };
    const wrapper = mountList(api, {}, (key) => translations[key] || key);
    wrappers.push(wrapper);
    await flushPromises();

    expect(wrapper.find('#resource-access-accepted-read td:nth-child(3)').text()).toBe('Granted: Read');
    expect(wrapper.find('#resource-access-pending-control td:nth-child(3)').text()).toBe('Requested: Read, Operate, Act');
    await wrapper.get('button.btn-green').trigger('click');
    await flushPromises();

    expect(api.act).not.toHaveBeenCalled();
    expect(wrapper.text()).toContain('Approve permissions?');
    expect(wrapper.text()).toContain('Device receiving access (destination):');
    expect(wrapper.text()).toContain('Device/channel being accessed (source):');
    expect(wrapper.find('.modal-confirm').text()).toContain('Destination device');
    expect(wrapper.find('.modal-confirm').text()).toContain('Source device');
    expect(wrapper.find('.modal-confirm').text()).toContain('Thermometer');
    expect(wrapper.find('.modal-confirm router-link-stub[to="/devices/30"]').exists()).toBe(true);
    expect(wrapper.find('.modal-confirm router-link-stub[to="/devices/20"]').exists()).toBe(true);
    expect(wrapper.find('.modal-confirm router-link-stub[to="/channels/42"]').exists()).toBe(true);
    expect(wrapper.text()).toContain('Read');
    expect(wrapper.text()).toContain('Read resource data.');
    expect(wrapper.text()).toContain('Operate');
    expect(wrapper.text()).toContain('Change resource settings.');
    expect(wrapper.text()).toContain('Act');
    expect(wrapper.text()).toContain('Trigger resource actions.');
    expect(wrapper.text()).toContain('Control also grants read access.');
    expect(wrapper.findAll('.modal-confirm li')).toHaveLength(3);

    await wrapper.get('.modal-confirm .confirm').trigger('click');
    await flushPromises();
    expect(api.act).toHaveBeenCalledWith('approve', controlRequest);
  });

  it('distinguishes granted rights from rejected rights', async () => {
    const api = {
      list: vi.fn().mockResolvedValue({
        items: [
          {...manualEntry, id: 'accepted', status: 'ACCEPTED', permissions: ['READ']},
          {...manualEntry, id: 'rejected', status: 'REJECTED', permissions: ['ACTION']},
        ],
        nextCursor: null,
      }),
    };
    const wrapper = mountList(api);
    wrappers.push(wrapper);
    await flushPromises();

    expect(wrapper.find('#resource-access-accepted td:nth-child(3)').text()).toBe('Granted: supLanAclPermissions_label_READ');
    expect(wrapper.find('#resource-access-rejected td:nth-child(3)').text()).toBe('Rejected: supLanAclPermissions_label_ACTION');
  });

  it('requests and displays all entries for the selected device without pagination', async () => {
    const items = Array.from({length: 105}, (_, index) => ({...manualEntry, id: `request-${index}`}));
    const api = {list: vi.fn().mockResolvedValue({items})};
    const wrapper = mountList(api, {deviceId: 30});
    wrappers.push(wrapper);
    await flushPromises();
    expect(api.list).toHaveBeenCalledOnce();
    expect(api.list).toHaveBeenCalledWith({deviceId: 30});
    expect(wrapper.findAll('tbody tr')).toHaveLength(105);
    expect(wrapper.text()).not.toContain('Page {page}');
    expect(wrapper.findAll('button').some((button) => ['Next', 'Previous'].includes(button.text()))).toBe(false);
  });

  it('filters the loaded list by requested status, both device roles, and effective READ permission', async () => {
    const entries = [
      {...manualEntry, id: 'source-pending-read'},
      {
        ...manualEntry,
        id: 'destination-pending-control',
        permissions: ['READ', 'CONTROL'],
        source: {...manualEntry.source, deviceId: 31, deviceName: 'Other source'},
        destination: {...manualEntry.destination, deviceId: 20, deviceName: 'Selected destination'},
      },
      {
        ...manualEntry,
        id: 'other-device-pending',
        source: {...manualEntry.source, deviceId: 32, deviceName: 'Other device source'},
        destination: {...manualEntry.destination, deviceId: 33, deviceName: 'Other device destination'},
      },
      {
        ...manualEntry,
        id: 'destination-rejected-action',
        status: 'REJECTED',
        permissions: ['ACTION'],
        destination: {...manualEntry.destination, deviceId: 20, deviceName: 'Selected destination'},
      },
      {...manualEntry, id: 'automatic', origin: 'CONFIGURATION', status: 'ACCEPTED', destination: {...manualEntry.destination, deviceId: 20}},
    ];
    const api = {list: vi.fn().mockResolvedValue({items: entries})};
    const wrapper = mountList(api);
    wrappers.push(wrapper);
    await flushPromises();

    expect(wrapper.get('.pending-count').text()).toBe('Pending: 3');
    expect(wrapper.get('.resource-access-actions').text()).toContain('Refresh');
    expect(wrapper.get('#resource-access-status-filter option[value="pending"]').text()).toBe('Pending (3)');
    await wrapper.get('#resource-access-device-filter').setValue('20');
    expect(wrapper.get('.pending-count').text()).toBe('Pending: 3');
    expect(wrapper.get('#resource-access-status-filter option[value="pending"]').text()).toBe('Pending (2)');
    expect(wrapper.findAll('tbody tr').map((row) => row.attributes('id'))).toEqual([
      'resource-access-source-pending-read',
      'resource-access-destination-pending-control',
      'resource-access-destination-rejected-action',
      'resource-access-automatic',
    ]);

    await wrapper.get('#resource-access-permission-filter').setValue('READ');
    expect(wrapper.get('#resource-access-status-filter option[value="pending"]').text()).toBe('Pending (2)');
    expect(wrapper.findAll('tbody tr').map((row) => row.attributes('id'))).toEqual([
      'resource-access-source-pending-read',
      'resource-access-destination-pending-control',
      'resource-access-automatic',
    ]);

    await wrapper.get('#resource-access-status-filter').setValue('rejected');
    expect(wrapper.get('#resource-access-status-filter option[value="pending"]').text()).toBe('Pending (2)');
    expect(wrapper.findAll('tbody tr')).toHaveLength(0);
    await wrapper.get('#resource-access-status-filter').setValue('all');
    await wrapper.get('#resource-access-permission-filter').setValue('all');
    await wrapper.get('#resource-access-status-filter').setValue('pending');
    expect(wrapper.findAll('tbody tr').map((row) => row.attributes('id'))).toEqual([
      'resource-access-source-pending-read',
      'resource-access-destination-pending-control',
    ]);
    expect(api.list).toHaveBeenCalledOnce();
  });

  it('shows the newest entries first without sortable table headers', async () => {
    const entries = [
      {...manualEntry, id: 'older', createdAt: '2026-03-08T10:00:00Z'},
      {...manualEntry, id: 'undated', createdAt: null},
      {...manualEntry, id: 'newer', createdAt: '2026-03-09T10:00:00Z'},
    ];
    const wrapper = mountList({list: vi.fn().mockResolvedValue({items: entries})});
    wrappers.push(wrapper);
    await flushPromises();

    expect(wrapper.findAll('tbody tr').map((row) => row.attributes('id'))).toEqual([
      'resource-access-newer',
      'resource-access-older',
      'resource-access-undated',
    ]);
    expect(wrapper.get('thead th:nth-child(6)').attributes('aria-sort')).toBe('descending');
    expect(wrapper.findAll('thead button')).toHaveLength(0);
  });

  it('selects and scrolls to an entry addressed by its resource-access hash', async () => {
    const router = resourceAccessRouter();
    await router.push('/resource-access#resource-access-request-1');
    const scrollIntoView = vi.fn();
    const getElementById = vi.spyOn(document, 'getElementById').mockImplementation((id) => (id === 'resource-access-request-1' ? {scrollIntoView} : null));
    const api = {list: vi.fn().mockResolvedValue({items: [manualEntry]})};
    const wrapper = mountList(api, {}, (key) => key, router);
    wrappers.push(wrapper);
    await flushPromises();

    expect(wrapper.get('#resource-access-request-1').classes()).toContain('resource-access-selected');
    expect(scrollIntoView).toHaveBeenCalledOnce();
    await wrapper.get('#resource-access-status-filter').setValue('rejected');
    await wrapper.get('button.refresh-entries').trigger('click');
    await flushPromises();
    expect(api.list).toHaveBeenCalledTimes(2);
    expect(wrapper.get('#resource-access-status-filter').element.value).toBe('rejected');
    expect(scrollIntoView).toHaveBeenCalledOnce();
    wrapper.unmount();
    wrappers.pop();
    getElementById.mockRestore();
  });

  it('reacts to same-route hash navigation, revealing the target and clearing obsolete selection', async () => {
    const otherEntry = {...manualEntry, id: 'request-2', status: 'ACCEPTED', permissions: ['ACTION']};
    const router = resourceAccessRouter();
    await router.push('/resource-access');
    const wrapper = mountList({list: vi.fn().mockResolvedValue({items: [manualEntry, otherEntry]})}, {}, (key) => key, router);
    wrappers.push(wrapper);
    await flushPromises();
    await wrapper.get('#resource-access-status-filter').setValue('rejected');
    await wrapper.get('#resource-access-device-filter').setValue('30');
    await wrapper.get('#resource-access-permission-filter').setValue('ACTION');
    expect(wrapper.findAll('tbody tr')).toHaveLength(0);

    await router.push('/resource-access#resource-access-request-1');
    await flushPromises();
    expect(wrapper.get('#resource-access-status-filter').element.value).toBe('all');
    expect(wrapper.get('#resource-access-device-filter').element.value).toBe('all');
    expect(wrapper.get('#resource-access-permission-filter').element.value).toBe('all');
    expect(wrapper.get('#resource-access-request-1').classes()).toContain('resource-access-selected');

    await router.push('/resource-access#resource-access-request-2');
    await flushPromises();
    expect(wrapper.get('#resource-access-request-1').classes()).not.toContain('resource-access-selected');
    expect(wrapper.get('#resource-access-request-2').classes()).toContain('resource-access-selected');
  });

  it('explains when a deep-linked entry is missing from the scoped list', async () => {
    const router = resourceAccessRouter();
    await router.push('/resource-access#resource-access-deleted-entry');
    const wrapper = mountList({list: vi.fn().mockResolvedValue({items: [manualEntry]})}, {}, (key) => key, router);
    wrappers.push(wrapper);
    await flushPromises();

    expect(wrapper.text()).toContain('The linked entry is not in this Resource access list.');
    expect(wrapper.text()).toContain('It may have been removed or may be outside the current device scope.');
  });

  it('revalidates a missing hash target when a pending refresh loads it', async () => {
    const linkedEntry = {...manualEntry, id: 'appeared-during-refresh', permissions: ['ACTION']};
    const refreshRequest = deferred();
    const router = resourceAccessRouter();
    await router.push('/resource-access');
    const api = {
      list: vi
        .fn()
        .mockResolvedValueOnce({items: [manualEntry]})
        .mockReturnValueOnce(refreshRequest.promise),
    };
    const wrapper = mountList(api, {}, (key) => key, router);
    wrappers.push(wrapper);
    await flushPromises();
    await wrapper.get('#resource-access-status-filter').setValue('rejected');
    await wrapper.get('#resource-access-device-filter').setValue('30');
    await wrapper.get('#resource-access-permission-filter').setValue('ACTION');

    await wrapper.get('button.refresh-entries').trigger('click');
    await flushPromises();
    await router.push('/resource-access#resource-access-appeared-during-refresh');
    await flushPromises();
    expect(wrapper.text()).toContain('The linked entry is not in this Resource access list.');
    expect(wrapper.get('#resource-access-status-filter').element.value).toBe('rejected');

    refreshRequest.resolve({items: [manualEntry, linkedEntry]});
    await flushPromises();

    expect(wrapper.text()).not.toContain('The linked entry is not in this Resource access list.');
    expect(wrapper.get('#resource-access-status-filter').element.value).toBe('all');
    expect(wrapper.get('#resource-access-device-filter').element.value).toBe('all');
    expect(wrapper.get('#resource-access-permission-filter').element.value).toBe('all');
    expect(wrapper.get('#resource-access-appeared-during-refresh').classes()).toContain('resource-access-selected');
  });

  it('refreshes normally, preserves filters, and exposes retry after a refresh error', async () => {
    const api = {
      list: vi
        .fn()
        .mockResolvedValueOnce({items: [manualEntry, {...manualEntry, id: 'other', permissions: ['ACTION']}]})
        .mockRejectedValueOnce(new Error('offline'))
        .mockResolvedValueOnce({items: [manualEntry, {...manualEntry, id: 'other', permissions: ['ACTION']}]}),
    };
    const wrapper = mountList(api, {deviceId: 30});
    wrappers.push(wrapper);
    await flushPromises();
    await wrapper.get('#resource-access-device-filter').setValue('30');
    await wrapper.get('#resource-access-permission-filter').setValue('READ');
    await wrapper.get('#resource-access-status-filter').setValue('pending');
    await wrapper.get('button.refresh-entries').trigger('click');
    await flushPromises();

    expect(api.list).toHaveBeenNthCalledWith(2, {deviceId: 30});
    expect(wrapper.text()).toContain('Resource access entries could not be loaded');
    await wrapper.get('.alert button').trigger('click');
    await flushPromises();

    expect(api.list).toHaveBeenCalledTimes(3);
    expect(api.list).toHaveBeenNthCalledWith(3, {deviceId: 30});
    expect(wrapper.get('#resource-access-device-filter').element.value).toBe('30');
    expect(wrapper.get('#resource-access-permission-filter').element.value).toBe('READ');
    expect(wrapper.get('#resource-access-status-filter').element.value).toBe('pending');
    expect(wrapper.findAll('tbody tr').map((row) => row.attributes('id'))).toEqual(['resource-access-request-1']);
  });

  it('resets the device filter when the device scope changes', async () => {
    const scopedEntry = {...manualEntry, source: {...manualEntry.source, deviceId: 20}};
    const newScopedEntry = {
      ...manualEntry,
      id: 'new-scope',
      source: {...manualEntry.source, deviceId: 40},
      destination: {...manualEntry.destination, deviceId: 50},
    };
    const api = {
      list: vi
        .fn()
        .mockResolvedValueOnce({items: [scopedEntry]})
        .mockResolvedValueOnce({items: [newScopedEntry]}),
    };
    const wrapper = mountList(api, {deviceId: 10});
    wrappers.push(wrapper);
    await flushPromises();
    await wrapper.get('#resource-access-device-filter').setValue('20');
    expect(wrapper.findAll('tbody tr')).toHaveLength(1);

    await wrapper.setProps({deviceId: 40});
    await flushPromises();

    expect(api.list).toHaveBeenNthCalledWith(2, {deviceId: 40});
    expect(wrapper.get('#resource-access-device-filter').element.value).toBe('all');
    expect(wrapper.findAll('tbody tr').map((row) => row.attributes('id'))).toEqual(['resource-access-new-scope']);
  });

  it('renders load failures as errors instead of a successful empty state', async () => {
    const api = {list: vi.fn().mockRejectedValue(new Error('offline'))};
    const wrapper = mountList(api);
    wrappers.push(wrapper);
    await flushPromises();

    expect(wrapper.text()).toContain('Resource access entries could not be loaded');
    expect(wrapper.text()).not.toContain('No resource access entries.');
  });

  it('asks the API for the guarded decision and exposes refresh on stale conflicts', async () => {
    const api = {
      list: vi.fn().mockResolvedValue({items: [manualEntry], nextCursor: null}),
      act: vi.fn().mockRejectedValue({status: 409}),
    };
    const wrapper = mountList(api);
    wrappers.push(wrapper);
    await flushPromises();
    await wrapper.get('button.btn-green').trigger('click');
    await wrapper.get('.modal-confirm .confirm').trigger('click');
    await flushPromises();

    expect(api.act).toHaveBeenCalledWith('approve', manualEntry);
    expect(wrapper.text()).toContain('This entry changed since it was loaded');
    expect(wrapper.text()).toContain('Refresh entries');
  });

  it('asks the user to refresh when an action targets an entry that was removed', async () => {
    const api = {
      list: vi.fn().mockResolvedValue({items: [manualEntry]}),
      act: vi.fn().mockRejectedValue({status: 404}),
    };
    const wrapper = mountList(api);
    wrappers.push(wrapper);
    await flushPromises();
    await wrapper.get('button.btn-danger').trigger('click');
    await wrapper.get('.modal-confirm .confirm').trigger('click');
    await flushPromises();

    expect(wrapper.text()).toContain('This entry is no longer available. Refresh the entries.');
    expect(wrapper.text()).toContain('Refresh entries');
  });

  it('reloads the list after a stale decision', async () => {
    const updatedEntry = {...manualEntry, status: 'ACCEPTED', revision: manualEntry.revision + 1, actions: ['remove']};
    const api = {
      list: vi
        .fn()
        .mockResolvedValueOnce({items: [manualEntry]})
        .mockResolvedValueOnce({items: [updatedEntry]}),
      act: vi.fn().mockRejectedValue({status: 409}),
    };
    const wrapper = mountList(api);
    wrappers.push(wrapper);
    await flushPromises();
    await wrapper.get('button.btn-green').trigger('click');
    await wrapper.get('.modal-confirm .confirm').trigger('click');
    await flushPromises();
    await wrapper
      .findAll('button')
      .find((button) => button.text() === 'Refresh entries')
      .trigger('click');
    await flushPromises();

    expect(api.list).toHaveBeenCalledTimes(2);
    expect(wrapper.find('#resource-access-request-1 .label').text()).toBe('supLanAclStatus_ACCEPTED');
  });

  it('explains independent access and delayed device application before removal', async () => {
    const api = {list: vi.fn().mockResolvedValue({items: [manualEntry], nextCursor: null})};
    const wrapper = mountList(api);
    wrappers.push(wrapper);
    await flushPromises();
    await wrapper.get('button.btn-danger').trigger('click');

    expect(wrapper.text()).toContain('Source and destination devices receive updates independently');
    expect(wrapper.text()).toContain('may apply the change later');
  });

  it('passes the security withdrawal explanation through i18n as a literal translation key', async () => {
    const explanation =
      'Source and destination devices receive updates independently. The source applies the withdrawal that prevents a modified destination from continuing to use access.';
    const componentSource = readFileSync('src/suplan/resource-access-list.vue', 'utf8');
    const collectorPattern = /\$t\(["'](.+?)["']\s*(,.+?)?[){]/;
    const collectorMarkerPattern = /["'](.+?)["'].*\/\/\s*i18n/;
    const extractedKey = componentSource
      .split('\n')
      .map((line) => line.match(collectorPattern)?.[1] || line.match(collectorMarkerPattern)?.[1])
      .find((key) => key === explanation);
    const api = {list: vi.fn().mockResolvedValue({items: [manualEntry], nextCursor: null})};
    const wrapper = mountList(api, {}, (key) => `translated:${key}`);
    wrappers.push(wrapper);
    await flushPromises();
    await wrapper.get('button.btn-danger').trigger('click');

    expect(extractedKey).toBe(explanation);
    expect(wrapper.text()).toContain(`translated:${explanation}`);
  });

  it('closes the remove confirmation after a failed request and leaves recovery controls visible', async () => {
    const api = {
      list: vi.fn().mockResolvedValue({items: [manualEntry], nextCursor: null}),
      act: vi.fn().mockRejectedValue({status: 409}),
    };
    const wrapper = mountList(api);
    wrappers.push(wrapper);
    await flushPromises();
    await wrapper.get('button.btn-danger').trigger('click');
    await wrapper.get('.modal-confirm .confirm').trigger('click');
    await flushPromises();

    expect(wrapper.find('.modal-mask').exists()).toBe(false);
    expect(wrapper.text()).toContain('Refresh entries');
  });
});
