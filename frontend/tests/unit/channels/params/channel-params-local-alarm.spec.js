import {shallowMount} from '@vue/test-utils';
import ChannelParamsForm from '@/channels/params/channel-params-form.vue';

describe('local alarm indication', () => {
  const mountForm = (config) =>
    shallowMount(ChannelParamsForm, {
      props: {channel: {config, function: {name: 'SMOKE_SENSOR'}}},
      global: {
        mocks: {$t: (text) => text},
        stubs: {
          ChannelParamsLocalAlarmIndication: false,
          Toggler: {name: 'Toggler', compatConfig: {MODE: 3}, props: ['modelValue'], emits: ['update:modelValue'], template: '<div />'},
        },
      },
    });

  it.each([true, false])('shows the reported boolean %s and updates it', async (value) => {
    const config = {localAlarmIndication: value};
    const wrapper = mountForm(config);
    const toggler = wrapper.findComponent({name: 'Toggler'});
    expect(toggler.exists()).toBe(true);
    expect(toggler.props('modelValue')).toBe(value);
    await toggler.vm.$emit('update:modelValue', !value);
    expect(config.localAlarmIndication).toBe(!value);
    expect(wrapper.emitted('change')).toHaveLength(1);
    wrapper.unmount();
  });

  it.each([{}, {localAlarmIndication: null}])('does not show a control without a reported boolean', (config) => {
    const wrapper = mountForm(config);
    expect(wrapper.findComponent({name: 'Toggler'}).exists()).toBe(false);
    expect(config.localAlarmIndication).not.toBe(false);
    wrapper.unmount();
  });
});
