import {beforeEach, describe, expect, it} from 'vitest';
import {mount} from '@vue/test-utils';
import {createPinia, setActivePinia} from 'pinia';
import {useDevicesStore} from '@/stores/devices-store';
import ThermalProtection from '@/devices/details/device-details-tab-settings-thermal-protection.vue';

describe('thermal protection settings', () => {
  let device;
  let pinia;

  beforeEach(() => {
    pinia = createPinia();
    setActivePinia(pinia);
    device = {
      id: 11,
      config: {
        thermalProtection: {threshold: 21, enabled: true},
        thermalProtectionConstraints: {minThreshold: 5, maxThreshold: 30, disableAllowed: true},
      },
    };
    useDevicesStore().all[device.id] = device;
  });

  function render() {
    return mount(ThermalProtection, {props: {device}, global: {plugins: [pinia], mocks: {$t: (key) => key}}});
  }

  it('shows the current temperature, units and range', () => {
    const wrapper = render();
    const threshold = wrapper.get('input[type=number]');
    expect(threshold.element.value).toBe('21');
    expect(threshold.attributes('min')).toBe('5');
    expect(threshold.attributes('max')).toBe('30');
    expect(wrapper.text()).toContain('5 – 30 °C');
    expect(wrapper.get('input[type=checkbox]').element.checked).toBe(true);
  });

  it('validates the range and emits changes', async () => {
    const wrapper = render();
    const threshold = wrapper.get('input[type=number]');
    await threshold.setValue(4);
    expect(threshold.element.validity.rangeUnderflow).toBe(true);
    await threshold.setValue(31);
    expect(threshold.element.validity.rangeOverflow).toBe(true);
    await threshold.setValue(20.5);
    expect(threshold.element.checkValidity()).toBe(true);
    expect(wrapper.emitted('change').at(-1)[0].thermalProtection.threshold).toBe(20.5);
  });

  it('disables threshold editing when protection is off', async () => {
    const wrapper = render();
    await wrapper.get('input[type=checkbox]').setValue(false);
    expect(wrapper.get('input[type=number]').element.disabled).toBe(true);
    expect(wrapper.emitted('change').at(-1)[0].thermalProtection.enabled).toBe(false);
    await wrapper.get('input[type=checkbox]').setValue(true);
    expect(wrapper.get('input[type=number]').element.disabled).toBe(false);
  });

  it('prevents disabling when the device prohibits it', () => {
    device.config.thermalProtectionConstraints.disableAllowed = false;
    const wrapper = render();
    expect(wrapper.get('input[type=checkbox]').element.disabled).toBe(true);
  });
});
