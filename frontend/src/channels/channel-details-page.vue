<template>
  <page-container :error="error">
    <loading-cover :loading="!channel || loading">
      <div v-if="channel" class="container">
        <BreadcrumbList :current="channelTitle">
          <router-link :to="{name: 'me'}">{{ $t('My SUPLA') }}</router-link>
          <router-link :to="{name: 'device', params: {id: channel.iodeviceId}}">{{ deviceTitle(channelDevice) }} </router-link>
          <template #alt v-if="channel.isVirtual">
            <router-link :to="{name: 'integrations.dataSources'}"> « {{ $t('Data sources') }} </router-link>
          </template>
        </BreadcrumbList>
        <div class="d-flex mt-3">
          <div class="flex-grow-1">
            <h1 v-title class="m-0">{{ channelTitle }}</h1>
            <h4>
              <span v-if="!channel.isVirtual">
                {{ $t(channel.type.caption) + (channel.type.name == 'UNSUPPORTED' ? ':' : ',') }}
                <span v-if="channel.type.name == 'UNSUPPORTED'">{{ channel.type.id }},</span>
              </span>
              <span v-if="!channel.isVirtual"> {{ $t('Channel No') }}: {{ channel.channelNumber }}, </span>
              {{ $t('ID') }}: {{ channel.id }}
            </h4>
          </div>
          <div>
            <ChannelDeleteButton :channel="channel" />
          </div>
        </div>
        <ChannelConflictDetailsWarning v-if="channel.conflictDetails" :channel="channel" />
        <div v-if="channelsStore.all[channel.id]?.state?.connectedCode === 'OFFLINE_REMOTE_WAKEUP_NOT_SUPPORTED'" class="alert alert-warning">
          {{ $t('This device cannot be remotely awakened. We are awaiting communication from the device...') }}
        </div>
        <div class="row">
          <div class="col-md-4 col-sm-12">
            <div class="details-page-block">
              <h3 class="text-center">{{ $t('Configuration') }}</h3>
              <div class="hover-editable hovered">
                <form @submit.prevent="saveChanges()">
                  <VirtualChannelInfo v-if="channel.isVirtual" :channel="channel" />
                  <dl>
                    <dd>{{ $t('Function') }}</dd>
                    <dt v-if="!channel.isVirtual" v-tooltip="hasPendingChanges && $t('Save or discard configuration changes first.')" class="text-center">
                      <a class="btn btn-default btn-block btn-wrapped" :class="{disabled: hasPendingChanges}" @click="changingFunction = true">
                        <p class="no-margin text-default">
                          {{ $t(channel.function.caption) }}
                          <span v-if="channel.function.name == 'UNSUPPORTED'">({{ channel.functionId }})</span>
                        </p>
                        <span v-if="channel.function.id" class="small">
                          {{ $t('Change function') }}
                        </span>
                        <span v-else class="small">
                          {{ $t('Choose channel function') }}
                        </span>
                      </a>
                    </dt>
                    <dt v-else>{{ $t(channel.function.caption) }}</dt>
                  </dl>
                  <dl>
                    <dd>{{ $t('Channel name') }}</dd>
                    <dt>
                      <input v-model="channel.caption" type="text" class="form-control text-center" :placeholder="$t('Default')" @keydown="updateChannel()" />
                    </dt>
                  </dl>
                  <dl v-if="channel.function.id && frozenShownInClientsState !== false">
                    <dd>{{ $t('Show on the Client’s devices') }}</dd>
                    <dt class="text-center">
                      <toggler
                        v-model="channel.hidden"
                        invert
                        :disabled="frozenShownInClientsState !== undefined"
                        @update:model-value="updateChannel()"
                      ></toggler>
                    </dt>
                  </dl>
                  <channel-params-form :channel="channel" @save="saveChanges()" @change="updateChannel()"></channel-params-form>
                  <transition-expand>
                    <ConfigConflictWarning v-if="configConflictDetected" class="mt-3 mb-0" @refresh="refreshChannelConfig()" />
                  </transition-expand>
                  <transition-expand>
                    <div v-if="!configConflictDetected && hasPendingChanges" class="text-center mt-3">
                      <a class="btn btn-grey mx-1" @click="cancelChanges()">
                        <i class="pe-7s-back"></i>
                        {{ $t('Cancel changes') }}
                      </a>
                      <button class="btn btn-white mx-1" type="submit">
                        <i class="pe-7s-diskette"></i>
                        {{ $t('Save changes') }}
                      </button>
                    </div>
                  </transition-expand>
                </form>
              </div>
            </div>
          </div>
          <div class="col-md-4 col-sm-6">
            <div class="details-page-block">
              <h3 class="text-center">{{ $t('Device') }}</h3>
              <div class="form-group">
                <device-tile :device="channelDevice"></device-tile>
              </div>
            </div>
            <div class="details-page-block">
              <h3 class="text-center">{{ $t('Location') }}</h3>
              <div
                v-tooltip.bottom="
                  (hasPendingChanges && $t('Save or discard configuration changes first.')) ||
                  (channel.inheritedLocation && $t('Channel is assigned to the I/O device location'))
                "
                class="form-group"
              >
                <SquareLocationChooser
                  v-model="channel.location"
                  :disabled="hasPendingChanges"
                  :square-link-class="channel.inheritedLocation ? 'yellow' : ''"
                  @chosen="(location) => changeLocation(location)"
                />
              </div>
              <div class="text-center">
                <a v-if="!channel.inheritedLocation && !hasPendingChanges" @click="changeLocation(null)">
                  {{ $t('Inherit I/O Device location') }}
                </a>
              </div>
            </div>
          </div>
          <div class="col-md-4 col-sm-6">
            <div class="details-page-block">
              <h3 class="text-center">{{ $t('State') }}</h3>
              <div class="text-center">
                <function-icon :model="channelsStore.all[channel.id] || channel" width="100" :flexible-width="true"></function-icon>
                <div v-if="channelFunctionIsChosen">
                  <span v-if="hasPendingChanges" v-tooltip.bottom="$t('Save or discard configuration changes first.')">
                    {{ $t('Change icon') }}
                  </span>
                  <channel-alternative-icon-chooser v-else :channel="channel" @change="saveChanges()"></channel-alternative-icon-chooser>
                </div>
                <channel-state-table v-if="channelFunctionIsChosen && !loading" class="py-3" :channel="channel"></channel-state-table>
                <ChannelMuteAlarmButton :channel="channelsStore.all[channel.id] || channel" class="mb-2" />
                <ChannelExtendedStateDisplay :channel="channelsStore.all[channel.id] || channel" condensed />
              </div>
            </div>
            <div v-if="hasActionsToExecute" class="details-page-block channel-actions">
              <h3 class="text-center">{{ $t('Actions') }}</h3>
              <div class="pt-3">
                <channel-action-executor :subject="channelsStore.all[channel.id]"></channel-action-executor>
              </div>
            </div>
            <ChannelDependenciesList :channel="channelsStore.all[channel.id] || channel" />
          </div>
        </div>
      </div>

      <ChannelDetailsTabs v-if="channel && !loading" :channel-id="channel.id" />
    </loading-cover>

    <channel-action-executor-modal v-if="executingAction" :subject="channel" @close="executingAction = false"></channel-action-executor-modal>

    <channel-function-edit-modal
      v-if="changingFunction"
      :channel="channel"
      :loading="loading"
      @cancel="changingFunction = false"
      @confirm="changeFunction($event)"
    ></channel-function-edit-modal>

    <dependencies-warning-modal
      v-if="changeFunctionConfirmationObject"
      header-i18n="Are you sure you want to change channel’s function?"
      description-i18n="Changing channel’s function will also result in the following changes."
      deleting-header-i18n="The items below depend on this channel function, so they will be deleted."
      removing-header-i18n="Channel reference will be removed from the items below."
      :loading="loading"
      :dependencies="changeFunctionConfirmationObject"
      @cancel="loading = changeFunctionConfirmationObject = undefined"
      @confirm="changeFunction(changeFunctionConfirmationObject.newFunction, false)"
    ></dependencies-warning-modal>

    <dependencies-warning-modal
      v-if="changeLocationConfirmationObject"
      header-i18n="Are you sure you want to change channel’s location?"
      description-i18n="Changing the location will also imply changing the location of the following items."
      deleting-header-i18n=""
      removing-header-i18n=""
      :loading="loading"
      :dependencies="changeLocationConfirmationObject"
      @cancel="loading = changeLocationConfirmationObject = undefined"
      @confirm="changeLocation(changeLocationConfirmationObject.newLocation, false)"
    ></dependencies-warning-modal>

    <dependencies-warning-modal
      v-if="saveConfigConfirmationObject"
      header-i18n="Are you sure you want to change channel’s visibility?"
      description-i18n="Changing channel’s visibility will also change the visibility of other items."
      removing-header-i18n=""
      :loading="loading"
      :dependencies="saveConfigConfirmationObject"
      @cancel="loading = saveConfigConfirmationObject = undefined"
      @confirm="saveChanges(false)"
    ></dependencies-warning-modal>

    <modal v-if="sleepingDeviceWarning" :header="$t('Device might be sleeping')" @confirm="sleepingDeviceWarning = false">
      {{ $t('If the device is currently in the sleep mode, the configuration changes you made will be applied after it is woken up.') }}
    </modal>
  </page-container>
</template>

<script>
  import {channelTitle, deviceTitle} from '../common/filters';
  import FunctionIcon from './function-icon.vue';
  import ChannelParamsForm from './params/channel-params-form.vue';
  import SquareLocationChooser from '../locations/square-location-chooser.vue';
  import ChannelAlternativeIconChooser from './channel-alternative-icon-chooser.vue';
  import ChannelStateTable from './channel-state-table.vue';
  import ChannelDetailsTabs from './channel-details-tabs.vue';
  import Toggler from '../common/gui/toggler.vue';
  import PageContainer from '../common/pages/page-container.vue';
  import ChannelFunctionEditModal from '@/channels/channel-function-edit-modal.vue';
  import DeviceTile from '@/devices/list/device-tile.vue';
  import EventBus from '@/common/event-bus';
  import DependenciesWarningModal from '@/channels/dependencies/dependencies-warning-modal.vue';
  import ChannelActionExecutor from '@/channels/action/channel-action-executor.vue';
  import ChannelActionExecutorModal from './action/channel-action-executor-modal.vue';
  import TransitionExpand from '../common/gui/transition-expand.vue';
  import {deepCopy, extendObject} from '@/common/utils';
  import ConfigConflictWarning from '@/channels/config-conflict-warning.vue';
  import ChannelConflictDetailsWarning from '@/channels/channel-conflict-details-warning.vue';
  import ChannelDeleteButton from '@/channels/channel-delete-button.vue';
  import {mapState, mapStores} from 'pinia';
  import {useChannelsStore} from '@/stores/channels-store';
  import ChannelDependenciesList from '@/channels/channel-dependencies-list.vue';
  import ChannelMuteAlarmButton from '@/channels/action/channel-mute-alarm-button.vue';
  import ChannelType from '@/common/enums/channel-type';
  import VirtualChannelInfo from '@/account/integrations/data-sources/virtual-channel-info.vue';
  import ChannelExtendedStateDisplay from '@/channels/action/channel-extended-state-display.vue';
  import LoadingCover from '@/common/gui/loaders/loading-cover.vue';
  import Modal from '@/common/modal.vue';
  import {api} from '@/api/api.js';
  import BreadcrumbList from '@/common/gui/breadcrumb/BreadcrumbList.vue';
  import {useDevicesStore} from '@/stores/devices-store.js';
  import {useThrottleFn} from '@vueuse/core';
  import {mergeChannelConfig} from '@/channels/merge-channel-config';
  import isEqual from 'lodash/isEqual';
  import {useLocationsStore} from '@/stores/locations-store.js';

  const storeConfigUpdate = Symbol('storeConfigUpdate');

  export default {
    components: {
      BreadcrumbList,
      Modal,
      LoadingCover,
      ChannelExtendedStateDisplay,
      VirtualChannelInfo,
      ChannelMuteAlarmButton,
      ChannelDependenciesList,
      ChannelDeleteButton,
      ChannelConflictDetailsWarning,
      ConfigConflictWarning,
      TransitionExpand,
      ChannelActionExecutorModal,
      ChannelActionExecutor,
      DependenciesWarningModal,
      DeviceTile,
      ChannelFunctionEditModal,
      PageContainer,
      ChannelDetailsTabs,
      ChannelStateTable,
      ChannelAlternativeIconChooser,
      SquareLocationChooser,
      ChannelParamsForm,
      FunctionIcon,
      Toggler,
    },
    props: ['id'],
    data() {
      return {
        channel: undefined,
        error: false,
        loading: false,
        hasPendingChanges: false,
        changingFunction: false,
        executingAction: false,
        changeFunctionConfirmationObject: undefined,
        changeLocationConfirmationObject: undefined,
        saveConfigConfirmationObject: undefined,
        sleepingDeviceWarning: false,
        onChangeListener: undefined,
        onCostSettingsChangeListener: undefined,
        configConflictDetected: false,
        storeConfigChangedWhileLoading: false,
      };
    },
    mounted() {
      this.fetchChannel();
      this.onChangeListener = (source) => {
        if (source !== storeConfigUpdate && this.channel) {
          this.channelsStore.fetchChannel(this.channel.id);
        }
      };
      EventBus.$on('channel-updated', this.onChangeListener);
      this.onCostSettingsChangeListener = (channelIds) => {
        if (channelIds.includes(Number(this.id))) this.refreshChannelConfig(false, ['simpleCostSettingsAvailable']);
      };
      EventBus.$on('channel-cost-settings-changed', this.onCostSettingsChangeListener);
    },
    beforeUnmount() {
      EventBus.$off('channel-updated', this.onChangeListener);
      EventBus.$off('channel-cost-settings-changed', this.onCostSettingsChangeListener);
    },
    watch: {
      id(l, a) {
        if (+l !== +a) {
          this.fetchChannel();
        }
      },
      storeConfig(config, previousConfig) {
        if (!this.channel || +this.channel.id !== +this.id || !config || isEqual(config, previousConfig)) {
          return;
        }
        if (this.loading) {
          this.storeConfigChangedWhileLoading = true;
        } else {
          this.syncStoreConfig(config);
          EventBus.$emit('channel-updated', storeConfigUpdate);
        }
      },
      loading(loading) {
        if (!loading && this.storeConfigChangedWhileLoading) {
          this.storeConfigChangedWhileLoading = false;
          if (this.storeConfig) {
            this.syncStoreConfig(this.storeConfig);
            EventBus.$emit('channel-updated', storeConfigUpdate);
          }
        }
      },
    },
    methods: {
      deviceTitle,
      syncStoreConfig(config) {
        if (this.configConflictDetected || !this.channel?.configBefore) {
          return;
        }
        const merged = mergeChannelConfig(this.channel.configBefore, this.channel.config, config);
        if (merged === undefined) {
          this.configConflictDetected = true;
        } else {
          this.channel.config = merged;
          this.channel.configBefore = deepCopy(config);
        }
      },
      channelRequest() {
        return api.get(`channels/${this.id}?include=location,supportedFunctions,actionTriggers`, {skipErrorHandler: [403, 404]});
      },
      fetchChannel() {
        this.channel = undefined;
        this.storeConfigChangedWhileLoading = false;
        this.loading = true;
        this.error = false;
        this.channelRequest()
          .then((response) => {
            this.channel = response.body;
            this.channel.enabled = !!this.channel.function.id;
            this.hasPendingChanges = this.loading = false;
            this.channel.configBefore = deepCopy(response.body.config);
            this.configConflictDetected = false;
          })
          .catch((response) => (this.error = response.status));
      },
      updateChannel() {
        if (this.frozenShownInClientsState !== undefined) {
          this.channel.hidden = !this.frozenShownInClientsState;
        }
        this.channel.hasPendingChanges = true;
        this.hasPendingChanges = true;
      },
      cancelChanges() {
        this.fetchChannel();
      },
      changeFunction(newFunction, safe = true) {
        this.channel.state = {};
        const channel = {...this.channel};
        channel.functionId = newFunction.id;
        channel.altIcon = 0;
        channel.userIconId = null;
        this.loading = true;
        this.changeFunctionConfirmationObject = undefined;
        api
          .put(`channels/${this.id}` + (safe ? '?safe=1' : ''), channel, {skipErrorHandler: [409]})
          .then((response) => {
            extendObject(this.channel, response.body);
            this.channel.configBefore = deepCopy(this.channel.config);
          })
          .then(() => this.afterSave())
          .then(() => this.$router.replace({name: 'channel', params: {id: this.channel.id}}))
          .catch((response) => {
            if (response.status === 409) {
              if (response.body.dependencies) {
                this.changeFunctionConfirmationObject = response.body;
                this.changeFunctionConfirmationObject.newFunction = newFunction;
              } else {
                this.configConflictDetected = true;
              }
            }
          })
          .finally(() => (this.changingFunction = this.loading = false));
      },
      saveChanges: useThrottleFn(function (safe = true) {
        this.loading = true;
        return api
          .put(`channels/${this.id}${safe ? '?safe=1' : ''}`, this.channel, {skipErrorHandler: [409]})
          .then((response) => {
            extendObject(this.channel, response.body);
            this.channel.configBefore = deepCopy(this.channel.config);
          })
          .then(() => this.channelsStore.fetchChannel(this.channel.id))
          .then(() => {
            this.saveConfigConfirmationObject = undefined;
            this.hasPendingChanges = false;
            this.channel.hasPendingChanges = false;
            EventBus.$emit('channel-updated');
          })
          .then(() => this.afterSave())
          .catch((response) => {
            if (response.status === 409) {
              if (response.body.dependencies) {
                this.saveConfigConfirmationObject = response.body;
              } else {
                this.configConflictDetected = true;
              }
            }
          })
          .finally(() => (this.loading = false));
      }, 1000),
      changeLocation(location, safe = true) {
        this.loading = true;
        const request = location ? {locationId: location.id} : {inheritedLocation: true};
        return api
          .put(`channels/${this.id}${safe ? '?safe=1' : ''}`, request, {skipErrorHandler: [409]})
          .then(() => {
            this.changeLocationConfirmationObject = undefined;
            this.channel.inheritedLocation = !location;
            if (!location) {
              location = this.locations[this.channelDevice.locationId];
            }
            this.channel.location = location;
          })
          .catch((response) => {
            if (response.status === 409) {
              this.changeLocationConfirmationObject = response.body;
              this.changeLocationConfirmationObject.newLocation = location;
            }
          })
          .finally(() => (this.loading = false));
      },
      afterSave() {
        if (this.channelDevice.sleepModeEnabled) {
          this.sleepingDeviceWarning = true;
        }
        return this.channelsStore.fetchAll(true);
      },
      refreshChannelConfig(showLoading = true, configFields) {
        this.loading = showLoading;
        return this.channelsStore.fetchChannel(this.channel.id).then((channel) => {
          if (configFields) {
            for (const field of configFields) {
              this.channel.config[field] = channel.config[field];
              this.channel.configBefore[field] = channel.config[field];
            }
            this.loading = false;
            return;
          }
          this.channel.relationsCount = channel.relationsCount;
          this.channel.config = deepCopy(channel.config);
          this.channel.configBefore = deepCopy(channel.configBefore);
          this.configConflictDetected = false;
          this.loading = false;
        });
      },
    },
    computed: {
      storeConfig() {
        return this.channelsStore.all[this.id]?.config;
      },
      ChannelType() {
        return ChannelType;
      },
      channelTitle() {
        return channelTitle(this.channel);
      },
      frozenShownInClientsState() {
        if (this.channel.config.controllingChannelId || this.channel.config.controllingSecondaryChannelId) {
          return true;
        }
        return undefined;
      },
      channelFunctionIsChosen() {
        return this.channel.function.id > 0 && this.channel.function.name != 'UNSUPPORTED';
      },
      hasActionsToExecute() {
        const noApiActionFunctions = ['VALVEPERCENTAGE'];
        return this.channel.possibleActions?.length && !noApiActionFunctions.includes(this.channel.function.name);
      },
      channelDevice() {
        return this.devices[this.channel.iodeviceId];
      },
      ...mapStores(useChannelsStore),
      ...mapStores(useLocationsStore),
      ...mapState(useDevicesStore, {devices: 'all'}),
    },
  };
</script>

<style scoped>
  :deep(.channel-actions .rgbw-parameters-command-selector) {
    display: none;
  }
</style>
