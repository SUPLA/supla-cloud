import {beforeEach, describe, expect, it, vi} from 'vitest';
import {flushPromises, mount} from '@vue/test-utils';
import {createPinia, setActivePinia} from 'pinia';
import {devicesApi} from '@/api/devices-api';
import {useDevicesStore} from '@/stores/devices-store';
import DeviceDetailsTab from '@/devices/details/device-details-tab.vue';
import DeviceDetailsTabBasicSettings from '@/devices/details/device-details-tab-basic-settings.vue';
import DeviceDetailsTabSettings from '@/devices/details/device-details-tab-settings.vue';

vi.mock('@/api/api.js', () => ({api: {patch: vi.fn()}}));
vi.mock('@/api/devices-api', () => ({devicesApi: {update: vi.fn()}}));

const device = {
  id: 11,
  comment: 'Original',
  enabled: true,
  config: {},
  connected: true,
  locked: false,
  flags: {remoteRestartAvailable: true},
  calcfgQueueableActions: {restartDevice: true},
};

describe('device settings and remote controls boundary', () => {
  let pinia;

  beforeEach(() => {
    pinia = createPinia();
    setActivePinia(pinia);
    vi.clearAllMocks();
    devicesApi.update.mockResolvedValue({});
    const store = useDevicesStore();
    store.all[device.id] = {...device};
    vi.spyOn(store, 'fetchDevice').mockResolvedValue();
  });

  it('gates remote controls for edits and clears the gate on cancel and save', async () => {
    const wrapper = mount(DeviceDetailsTab, {
      props: {device},
      global: {
        plugins: [pinia],
        mocks: {$t: (value) => value},
        stubs: {
          DeviceDetailsTabLocation: true,
          DeviceDetailsTabFirmwareInfo: true,
          AccordionRoot: {template: '<div><slot /></div>'},
          AccordionItem: {template: '<div><slot /></div>'},
          DeviceDetailsTabSettingsLed: true,
          DeviceDetailsTabSettingsUpdates: true,
          DeviceDetailsTabSettingsModbus: true,
          DeviceDetailsTabSettingsUserInterface: true,
          DeviceDetailsTabSettingsDatetime: true,
          TransitionExpand: {template: '<div><slot /></div>'},
          DependenciesWarningModal: true,
          DeviceEnterConfigurationModeButton: true,
          DeviceIdentifyDeviceButton: true,
          DeviceRemoteFactoryResetButton: true,
          DeviceSetCfgPasswordButton: true,
        },
      },
    });
    const restartButton = () => wrapper.findAll('button').find((button) => button.text().includes('Restart the device'));

    expect(restartButton().element.disabled).toBe(false);
    wrapper.findComponent(DeviceDetailsTabBasicSettings).vm.$emit('change', {comment: 'Changed'});
    await wrapper.vm.$nextTick();
    expect(restartButton().element.disabled).toBe(true);
    expect(device.hasPendingChanges).toBeUndefined();

    await wrapper.get('button[type="button"]').trigger('click');
    await flushPromises();
    expect(restartButton().element.disabled).toBe(false);

    wrapper.findComponent(DeviceDetailsTabBasicSettings).vm.$emit('change', {comment: 'Changed again'});
    await wrapper.vm.$nextTick();
    expect(restartButton().element.disabled).toBe(true);
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(devicesApi.update).toHaveBeenCalledOnce();
    expect(restartButton().element.disabled).toBe(false);
  });

  it('hides thermal protection on unsupported devices', () => {
    const wrapper = mount(DeviceDetailsTabSettings, {
      props: {device},
      global: {
        plugins: [pinia],
        mocks: {$t: (value) => value},
        stubs: {DeviceDetailsTabBasicSettings: true, AccordionRoot: {template: '<div><slot /></div>'}},
      },
    });
    expect(wrapper.text()).not.toContain('Thermal protection');
    expect(wrapper.find('#input-activation').exists()).toBe(false);
  });

  it('saves an input activation change and retains it after an API error', async () => {
    const inputDevice = {
      ...device,
      config: {inputActivation: 'GND', inputActivationAvailable: ['GND', 'VCC'], buttonVolume: 20},
    };
    useDevicesStore().all[device.id] = inputDevice;
    const wrapper = mount(DeviceDetailsTabSettings, {
      props: {device: inputDevice},
      global: {
        plugins: [pinia],
        mocks: {$t: (value) => value},
        stubs: {
          DeviceDetailsTabBasicSettings: true,
          DeviceDetailsTabSettingsUserInterface: true,
          AccordionRoot: {template: '<div><slot /></div>'},
          AccordionItem: {template: '<div><slot /></div>'},
          TransitionExpand: {template: '<div><slot /></div>'},
        },
      },
    });
    await wrapper.get('#input-activation').setValue('VCC');
    devicesApi.update.mockRejectedValueOnce({status: 400});
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Save changes');
    expect(devicesApi.update.mock.calls[0][1].config.inputActivation).toBe('VCC');
    expect(devicesApi.update.mock.calls[0][1].config.inputActivationAvailable).toBeUndefined();
    expect(devicesApi.update.mock.calls[0][1].config.buttonVolume).toBe(20);
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).not.toContain('Save changes');
  });

  it('saves thermal protection and retains pending changes after an API error', async () => {
    const thermalDevice = {
      ...device,
      config: {
        thermalProtection: {threshold: 21, enabled: true},
        thermalProtectionConstraints: {minThreshold: 5, maxThreshold: 30, disableAllowed: true},
      },
    };
    useDevicesStore().all[device.id] = thermalDevice;
    const wrapper = mount(DeviceDetailsTabSettings, {
      props: {device: thermalDevice},
      global: {
        plugins: [pinia],
        mocks: {$t: (value) => value},
        stubs: {
          DeviceDetailsTabBasicSettings: true,
          AccordionRoot: {template: '<div><slot /></div>'},
          AccordionItem: {template: '<div><slot /></div>'},
          TransitionExpand: {template: '<div><slot /></div>'},
        },
      },
    });
    await wrapper.get('input[type=number]').setValue(22);
    devicesApi.update.mockRejectedValueOnce({status: 400});
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(wrapper.text()).toContain('Save changes');
    expect(devicesApi.update.mock.calls[0][1].config.thermalProtection.threshold).toBe(22);
    await wrapper.get('form').trigger('submit');
    await flushPromises();
    expect(devicesApi.update).toHaveBeenCalledTimes(2);
    expect(wrapper.text()).not.toContain('Save changes');
  });
});
