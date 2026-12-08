import {describe, expect, it} from 'vitest';
import {flushPromises, mount} from '@vue/test-utils';
import {defineComponent, h, reactive} from 'vue';
import {createMemoryHistory, createRouter, RouterView} from 'vue-router';
import DeviceDetailsTabs from '@/devices/details/device-details-tabs.vue';
import routes from '@/router/routes';

describe('device default tab', () => {
  async function setup(device, path) {
    const deviceRoute = routes.find((route) => route.name === 'device');
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        {
          ...deviceRoute,
          component: defineComponent({render: () => h(DeviceDetailsTabs, {device})}),
          children: deviceRoute.children.map((route) => ({...route, component: defineComponent({template: '<div>Tab content</div>'})})),
        },
      ],
    });
    await router.push(path);
    await router.isReady();
    const wrapper = mount(RouterView, {global: {plugins: [router], mocks: {$t: (key) => key}}});
    await flushPromises();
    return {router, wrapper};
  }

  it('opens the default tab when navigating from a device tab to the device URL', async () => {
    const device = {id: 5, locked: false, flags: {suplanSupported: true}, relationsCount: {managedNotifications: 0}};
    const {router, wrapper} = await setup(device, '/devices/5/resource-access');
    await router.push('/devices/5');
    await flushPromises();

    expect(router.currentRoute.value.name).toBe('device.channels');
    expect(wrapper.text()).toContain('Tab content');
    wrapper.unmount();
  });

  it('opens the unlock tab for a locked device reached directly', async () => {
    const device = {id: 5, locked: true, relationsCount: {managedNotifications: 0}};
    const {router, wrapper} = await setup(device, '/devices/5');
    expect(router.currentRoute.value.name).toBe('device.unlock');
    wrapper.unmount();
  });

  it('waits for the new device before choosing its default tab', async () => {
    const device = reactive({id: 5, locked: false, flags: {suplanSupported: true}, relationsCount: {managedNotifications: 0}});
    const {router, wrapper} = await setup(device, '/devices/5/resource-access');
    await router.push('/devices/6');
    await flushPromises();
    expect(router.currentRoute.value.fullPath).toBe('/devices/6');

    device.id = 6;
    device.locked = true;
    await flushPromises();
    expect(router.currentRoute.value.fullPath).toBe('/devices/6/unlock');
    wrapper.unmount();
  });

  it.each([
    [false, true, true],
    [false, false, false],
    [true, true, false],
    [true, false, false],
  ])('shows local communication for locked=%s and SupLAN=%s: %s', async (locked, suplanSupported, visible) => {
    const device = {id: 5, locked, flags: {suplanSupported}, relationsCount: {managedNotifications: 0}};
    const {router, wrapper} = await setup(device, '/devices/5/resource-access');
    expect(wrapper.findAll('router-link-stub').some((link) => link.text() === 'Local communication')).toBe(visible);
    expect(router.currentRoute.value.name).toBe(visible ? 'device.resourceAccess' : locked ? 'device.unlock' : 'device.channels');
    wrapper.unmount();
  });
});
