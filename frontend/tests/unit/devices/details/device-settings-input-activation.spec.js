import {beforeEach, describe, expect, it} from 'vitest';
import {mount} from '@vue/test-utils';
import {createPinia, setActivePinia} from 'pinia';
import {useDevicesStore} from '@/stores/devices-store';
import InputActivation from '@/devices/details/device-details-tab-settings-input-activation.vue';

describe('input activation settings', () => {
  let device;
  let pinia;

  beforeEach(() => {
    pinia = createPinia();
    setActivePinia(pinia);
    device = {id: 11, config: {inputActivation: 'GND', inputActivationAvailable: ['GND', 'VCC']}};
    useDevicesStore().all[device.id] = device;
  });

  function render() {
    return mount(InputActivation, {props: {device}, global: {plugins: [pinia], mocks: {$t: (key) => key}}});
  }

  it('displays the current mode and only the reported choices', () => {
    const wrapper = render();
    expect(wrapper.get('select').element.value).toBe('GND');
    expect(wrapper.findAll('option').map((option) => option.element.value)).toEqual(['GND', 'VCC']);
  });

  it('emits a newly selected mode', async () => {
    const wrapper = render();
    await wrapper.get('select').setValue('VCC');
    expect(wrapper.emitted('change').at(-1)[0]).toEqual({inputActivation: 'VCC'});
  });

  it('allows repairing an unavailable current mode', async () => {
    device.config.inputActivation = 'GND_OR_VCC';
    const wrapper = render();
    expect(wrapper.get('option').element.disabled).toBe(true);
    expect(wrapper.text()).toContain('Current mode is not available');
    await wrapper.get('select').setValue('GND');
    expect(wrapper.emitted('change').at(-1)[0]).toEqual({inputActivation: 'GND'});
  });
});
