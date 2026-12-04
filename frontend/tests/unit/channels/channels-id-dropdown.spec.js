import {flushPromises, mount} from '@vue/test-utils';
import {defineComponent} from 'vue';
import ChannelsIdDropdown from '@/devices/channels-id-dropdown.vue';
import {api} from '@/api/api.js';
import {createTestingPinia} from '@pinia/testing';
import {useChannelsStore} from '@/stores/channels-store';

vi.mock('@/api/api.js', () => ({api: {get: vi.fn()}}));

const ChannelsDropdownStub = defineComponent({
  props: ['value'],
  emits: ['input'],
  template: '<div><span data-testid="selected">{{ value?.id }}</span><button data-testid="change" @click="$emit(\'input\', {id: 99})">change</button></div>',
});

it('keeps the selected identity while details are missing and ignores an older response', async () => {
  const first = {};
  const second = {};
  api.get.mockReturnValueOnce(new Promise((resolve) => (first.resolve = resolve))).mockReturnValueOnce(new Promise((resolve) => (second.resolve = resolve)));
  const wrapper = mount(ChannelsIdDropdown, {
    props: {value: 10},
    global: {stubs: {ChannelsDropdown: ChannelsDropdownStub}},
  });
  await flushPromises();
  expect(wrapper.get('[data-testid="selected"]').text()).toBe('10');
  await wrapper.setProps({value: 20});
  second.resolve({body: {id: 20, caption: 'Current'}});
  await flushPromises();
  first.resolve({body: {id: 10, caption: 'Outdated'}});
  await flushPromises();
  expect(wrapper.get('[data-testid="selected"]').text()).toBe('20');
  expect(wrapper.emitted('channelChanged').at(-1)).toEqual([{id: 20, caption: 'Current'}]);
  expect(wrapper.emitted('input')).toBeUndefined();
  wrapper.unmount();
});

it('retains the selected identity after an unavailable-channel response without mutating config', async () => {
  api.get.mockRejectedValue({status: 404});
  const wrapper = mount(ChannelsIdDropdown, {
    props: {value: 42},
    global: {stubs: {ChannelsDropdown: ChannelsDropdownStub}},
  });
  await flushPromises();
  expect(wrapper.get('[data-testid="selected"]').text()).toBe('42');
  expect(wrapper.vm.channelUnavailable).toBe(true);
  expect(wrapper.get('[role="alert"]').text()).toContain('ID42');
  await wrapper.get('button.btn').trigger('click');
  expect(wrapper.emitted('input').at(-1)).toEqual([0]);
  expect(wrapper.emitted('channelChanged').at(-1)).toEqual([undefined]);
  wrapper.unmount();
});

it('uses request identity as well as selected ID to fence A-B-A responses', async () => {
  const requests = [];
  api.get.mockImplementation(() => new Promise((resolve) => requests.push(resolve)));
  const wrapper = mount(ChannelsIdDropdown, {
    props: {value: 10},
    global: {stubs: {ChannelsDropdown: ChannelsDropdownStub}},
  });
  await wrapper.setProps({value: 20});
  await wrapper.setProps({value: 10});
  requests[2]({body: {id: 10, caption: 'Newest A'}});
  await flushPromises();
  requests[0]({body: {id: 10, caption: 'Old A'}});
  requests[1]({body: {id: 20, caption: 'B'}});
  await flushPromises();
  expect(wrapper.emitted('channelChanged').at(-1)).toEqual([{id: 10, caption: 'Newest A'}]);
  expect(wrapper.get('[data-testid="selected"]').text()).toBe('10');
  wrapper.unmount();
});

it('invalidates an in-flight lookup as soon as the user changes selection', async () => {
  let resolveLookup;
  api.get.mockReturnValue(new Promise((resolve) => (resolveLookup = resolve)));
  const wrapper = mount(ChannelsIdDropdown, {
    props: {value: 10},
    global: {stubs: {ChannelsDropdown: ChannelsDropdownStub}},
  });
  await wrapper.get('[data-testid="change"]').trigger('click');
  resolveLookup({body: {id: 10, caption: 'Outdated'}});
  await flushPromises();
  expect(wrapper.emitted('input').at(-1)).toEqual([99]);
  expect(wrapper.get('[data-testid="selected"]').text()).toBe('99');
  expect(wrapper.emitted('channelChanged').at(-1)).toEqual([{id: 99}]);
  wrapper.unmount();
});

it('shows and allows clearing a missing selected channel through the real dropdown chain', async () => {
  api.get.mockRejectedValue({status: 404});
  const parent = mount(
    {
      components: {ChannelsIdDropdown},
      data: () => ({selectedId: 42}),
      template: '<ChannelsIdDropdown v-model="selectedId" :params="{}" />',
    },
    {
      global: {
        plugins: [
          createTestingPinia({
            initialState: {
              channels: {all: {}, ids: []},
              devices: {all: {1: {id: 1, name: 'Device'}}},
              locations: {all: {1: {id: 1, caption: 'Location'}}},
            },
          }),
        ],
      },
    }
  );
  await flushPromises();
  expect(parent.get('[role="alert"]').text()).toContain('ID42');
  expect(parent.get('select').element.tomselect.isDisabled).toBe(true);
  await parent.get('button.btn').trigger('click');
  await flushPromises();
  expect(parent.vm.selectedId).toBe(0);
  expect(parent.find('[role="alert"]').exists()).toBe(false);
  parent.get('select').element.tomselect.destroy();
  parent.unmount();
});

it('retains a successfully loaded selection as removable when it disappears from the refreshed options', async () => {
  const channel = {
    id: 21,
    caption: 'Selected channel',
    fullCaption: 'Selected channel',
    iodeviceId: 1,
    locationId: 1,
    function: {caption: 'Thermometer'},
    functionId: 1,
  };
  api.get.mockResolvedValue({body: channel});
  const pinia = createTestingPinia({
    initialState: {
      channels: {all: {[channel.id]: channel}, ids: [channel.id]},
      devices: {all: {1: {id: 1, name: 'Device'}}},
      locations: {all: {1: {id: 1, caption: 'Location'}}},
    },
  });
  const parent = mount(
    {
      components: {ChannelsIdDropdown},
      data: () => ({selectedId: channel.id, candidateFilter: () => true}),
      template: '<ChannelsIdDropdown v-model="selectedId" :params="{}" :filter="candidateFilter" />',
    },
    {global: {plugins: [pinia]}}
  );
  await flushPromises();
  expect(parent.find('[role="alert"]').exists()).toBe(false);
  expect(parent.get('select').element.tomselect.items).toEqual(['21']);

  parent.vm.candidateFilter = () => false;
  await flushPromises();
  expect(parent.get('[role="alert"]').text()).toContain('ID21');
  parent.vm.candidateFilter = () => true;
  await flushPromises();
  expect(parent.find('[role="alert"]').exists()).toBe(false);

  const channels = useChannelsStore(pinia);
  channels.all = {};
  channels.ids = [];
  await flushPromises();

  expect(parent.get('[role="alert"]').text()).toContain('ID21');
  expect(parent.get('select').element.tomselect.isDisabled).toBe(true);
  expect(parent.get('[role="alert"] button').exists()).toBe(true);
  await parent.get('[role="alert"] button').trigger('click');
  await flushPromises();
  expect(parent.vm.selectedId).toBe(0);
  expect(parent.find('[role="alert"]').exists()).toBe(false);
  parent.get('select').element.tomselect.destroy();
  parent.unmount();
});

it.each([
  {hideNone: true, disabled: false},
  {hideNone: false, disabled: true},
])('does not offer fallback removal when hideNone or disabled protects the field (%o)', async ({hideNone, disabled}) => {
  api.get.mockResolvedValue({body: {id: 21, caption: 'Selected channel'}});
  const pinia = createTestingPinia({
    initialState: {
      channels: {all: {}, ids: []},
      devices: {all: {}},
      locations: {all: {}},
    },
  });
  const parent = mount(
    {
      components: {ChannelsIdDropdown},
      data: () => ({selectedId: 21}),
      template: `<ChannelsIdDropdown v-model="selectedId" :params="{}" :hide-none="${hideNone}" :disabled="${disabled}" />`,
    },
    {global: {plugins: [pinia]}}
  );
  await flushPromises();
  expect(parent.get('[role="alert"]').text()).toContain('ID21');
  expect(parent.find('[role="alert"] button').exists()).toBe(false);
  expect(parent.vm.selectedId).toBe(21);
  parent.get('select').element.tomselect.destroy();
  parent.unmount();
});
