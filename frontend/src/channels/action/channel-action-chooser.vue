<template>
  <div :class="['channel-action-chooser', `channel-action-chooser-action-${action && action.id}`]">
    <div class="w-100">
      <div v-if="isSlaveThermostat" class="alert alert-info">
        {{ $t('This thermostat is controlled by another device.') }}
        <i18n-t keypath="Use {theMasterThermostat} to control this device." tag="span">
          <template #theMasterThermostat>
            <router-link :to="{name: 'channel.thermostatPrograms', params: {id: subject.config.masterThermostatChannelId}}">
              {{ $t('the master thermostat ID{id}', {id: subject.config.masterThermostatChannelId}) }}
            </router-link>
          </template>
        </i18n-t>
      </div>
      <div :class="['panel-group panel-accordion m-0', {'panel-accordion-disabled': isDisabled}]">
        <div
          v-for="possibleAction in actionsToShow"
          :key="possibleAction.id"
          :class="[
            {
              'panel panel-default': possibleAction.name !== 'SEND',
              'panel-success': isSelected(possibleAction.id),
              'action-without-params': !ChannelFunctionAction.requiresParams(possibleAction.id),
            },
          ]"
        >
          <div v-show="possibleAction.name !== 'SEND'" class="panel-heading" @click="changeAction(possibleAction)">
            <a role="button" tabindex="0" class="text-inherit" @keydown.enter.stop="changeAction(possibleAction)">
              {{ actionCaption(possibleAction, subject) }}
            </a>
            <div>
              <button-loading-dots v-if="executing.includes(possibleAction.id)"></button-loading-dots>
              <fa v-else-if="isSelected(possibleAction.id)" :icon="faCheck()" />
              <fa v-else-if="ChannelFunctionAction.requiresParams(possibleAction.id)" :icon="faCog()" />
              <fa v-else :icon="faPlay()" />
            </div>
          </div>
          <transition-expand>
            <div
              v-if="ChannelFunctionAction.requiresParams(possibleAction.id) && action && action.id === possibleAction.id"
              :class="{'panel-body': possibleAction.name !== 'SEND'}"
            >
              <div
                v-if="
                  [
                    ChannelFunctionAction.REVEAL_PARTIALLY,
                    ChannelFunctionAction.SHUT_PARTIALLY,
                    ChannelFunctionAction.OPEN_PARTIALLY,
                    ChannelFunctionAction.CLOSE_PARTIALLY,
                  ].includes(action.id)
                "
              >
                <PartialPercentageParamSetter v-model="param" :subject="subject" @input="paramsChanged()" />
              </div>
              <div v-if="action.id === ChannelFunctionAction.SET_RGBW_PARAMETERS">
                <RgbwParametersSetter v-model="param" :subject="subject" @update:model-value="paramsChanged()" :disabeld="isDisabled" />
              </div>
              <div v-if="action.id === ChannelFunctionAction.SET">
                <digiglass-parameters-setter
                  v-if="subject.function.name.match(/^DIGIGLASS.+/)"
                  v-model="param"
                  :subject="subject"
                  @input="paramsChanged()"
                ></digiglass-parameters-setter>
              </div>
              <div v-if="action.id === ChannelFunctionAction.COPY">
                <channels-id-dropdown
                  v-model="param.sourceChannelId"
                  :hide-none="true"
                  :params="`function=${subject.function.id}&skipIds=${(subject.ownSubjectType === 'channel' && subject.id) || ''}`"
                  @input="paramsChanged()"
                ></channels-id-dropdown>
              </div>
              <div v-if="action.id === ChannelFunctionAction.TURN_OFF_WITH_DURATION">
                <DurationParamSetter v-model="param.durationMs" :with-calendar="executorMode" hide-no-timer disable-ms @input="paramsChanged()" />
              </div>
              <div v-if="action.id === ChannelFunctionAction.HVAC_SET_TEMPERATURES || action.id === ChannelFunctionAction.HVAC_SET_TEMPERATURE">
                <HvacSetpointsSetter v-model="temperatureSetpoints" :subject="subject" @input="paramsChanged()" />
              </div>
              <div v-if="[ChannelFunctionAction.SET_AT_PARAMETERS, ChannelFunctionAction.SET_RELAY_PARAMETERS].includes(action.id)">
                <label for="channel-mode">{{ $t('Mode') }}</label>
                <select id="channel-mode" v-model="param.mode" class="form-control" @change="modeChanged()">
                  <option :value="undefined" disabled>{{ $t('Select mode') }}</option>
                  <option v-for="mode in availableModeParameters" :key="mode.value" :value="mode.value">{{ mode.caption }}</option>
                </select>
                <div v-if="param.mode === 'CMD_TEMPORARY_UNLOCK'" class="mt-3">
                  <p>{{ $t('The device may reject the temporary unlock command.') }}</p>
                  <label for="channel-mode-duration">{{ $t('Duration in seconds (0 uses the device setting)') }}</label>
                  <input
                    id="channel-mode-duration"
                    class="form-control"
                    type="number"
                    min="0"
                    max="64800"
                    step="1"
                    :value="param.durationSec"
                    @input="modeDurationChanged($event.target.value)"
                  />
                </div>
              </div>
              <div v-if="action.id === ChannelFunctionAction.SEND">
                <NotificationForm v-model="param" display-validation-errors :subject="contextSubject" @input="paramsChanged()" />
              </div>
              <div v-if="executorMode" class="mt-3">
                <button
                  :class="['btn btn-block btn-execute', {'btn-grey': !isSelected(possibleAction.id), 'btn-green': isSelected(possibleAction.id)}]"
                  type="button"
                  :disabled="!isFullySpecified || executing.includes(action.id)"
                  @click="updateModel()"
                >
                  <span class="text-inherit">
                    {{ executed.includes(action.id) ? $t('executed') : $t('Execute') }}
                  </span>
                  <span>
                    <button-loading-dots v-if="executing.includes(possibleAction.id)"></button-loading-dots>
                    <fa v-else-if="isSelected(possibleAction.id)" :icon="faCheck()" />
                    <fa v-else :icon="faPlay()" />
                  </span>
                </button>
              </div>
            </div>
          </transition-expand>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
  import TransitionExpand from '../../common/gui/transition-expand.vue';
  import RgbwParametersSetter from './rgbw-parameters-setter.vue';
  import DigiglassParametersSetter from './digiglass-parameters-setter.vue';
  import ChannelsIdDropdown from '../../devices/channels-id-dropdown.vue';
  import ChannelFunction from '../../common/enums/channel-function';
  import ChannelFunctionAction from '../../common/enums/channel-function-action';
  import NotificationForm from '@/notifications/notification-form.vue';
  import {isEqual} from 'lodash';
  import DurationParamSetter from '@/channels/action/duration-param-setter.vue';
  import HvacSetpointsSetter from '@/channels/action/hvac-setpoints-setter.vue';
  import PartialPercentageParamSetter from '@/channels/action/partial-percentage-param-setter.vue';
  import {actionCaption} from '@/channels/channel-helpers';
  import ButtonLoadingDots from '@/common/gui/loaders/button-loading-dots.vue';
  import {faCheck, faCog, faPlay} from '@fortawesome/free-solid-svg-icons';

  export default {
    components: {
      ButtonLoadingDots,
      PartialPercentageParamSetter,
      HvacSetpointsSetter,
      DurationParamSetter,
      NotificationForm,
      ChannelsIdDropdown,
      DigiglassParametersSetter,
      RgbwParametersSetter,
      TransitionExpand,
    },
    props: {
      subject: {type: Object},
      contextSubject: {type: Object},
      value: {type: Object},
      disabled: {type: Boolean, default: false},
      possibleActionFilter: {type: Function, required: false, default: () => true},
      allowTemporaryUnlock: {type: Boolean, default: true},
      executorMode: {type: Boolean, default: false},
      alwaysSelectFirstAction: {type: Boolean, default: false},
      executing: {type: Array, default: () => []},
      executed: {type: Array, default: () => []},
    },
    data() {
      return {
        action: {},
        param: {},
        paramHistory: {},
        ChannelFunction,
        ChannelFunctionAction,
      };
    },
    computed: {
      actionsToShow() {
        return ((this.subject || {}).possibleActions || []).filter((action) => this.shouldShowAction(action));
      },
      isFullySpecified() {
        if (!this.action?.id) {
          return false;
        }
        if (ChannelFunctionAction.requiresParams(this.action.id)) {
          return ChannelFunctionAction.paramsValid(this.action.id, this.param);
        } else {
          return true;
        }
      },
      modelValue() {
        const param = ChannelFunctionAction.requiresParams(this.action?.id) ? {...this.param} : null;
        return this.isFullySpecified ? {id: this.action.id, param} : undefined;
      },
      temperatureSetpoints: {
        get() {
          if (this.action.id === ChannelFunctionAction.HVAC_SET_TEMPERATURE) {
            return {heat: this.param.temperature, cool: this.param.temperature};
          } else {
            return {heat: this.param.temperatureHeat, cool: this.param.temperatureCool};
          }
        },
        set(setpoints) {
          if (this.action.id === ChannelFunctionAction.HVAC_SET_TEMPERATURE) {
            this.param.temperature = Number.isFinite(setpoints.heat) ? setpoints.heat : setpoints.cool;
          } else {
            this.param.temperatureHeat = setpoints.heat;
            this.param.temperatureCool = setpoints.cool;
          }
        },
      },
      isSlaveThermostat() {
        return !!this.subject?.config?.masterThermostatChannelId;
      },
      isDisabled() {
        return this.disabled || !!this.isSlaveThermostat;
      },
      availableModeParameters() {
        const config = this.subject?.config || {};
        const supported = (flag) => config[flag] !== false;
        if (this.action?.id === ChannelFunctionAction.SET_AT_PARAMETERS) {
          return [
            {value: 'NOT_SET', caption: this.$t('Not set')},
            {value: 'LOCKED', caption: this.$t('Locked')},
            ...(supported('buttonTemporaryUnlockSupported')
              ? [
                  {value: 'LOCKED_TEMPORARY_UNLOCK_ALLOWED', caption: this.$t('Locked, temporary unlock allowed')},
                  ...(this.allowTemporaryUnlock ? [{value: 'CMD_TEMPORARY_UNLOCK', caption: this.$t('Temporary unlock')}] : []),
                ]
              : []),
          ];
        }
        return [
          ...(supported('relayModeNotSetSupported') ? [{value: 'NOT_SET', caption: this.$t('Not set')}] : []),
          ...(supported('relayModeStartSupported')
            ? [
                {value: 'START_ON', caption: this.$t('Start on')},
                {value: 'START_OFF', caption: this.$t('Start off')},
              ]
            : []),
          ...(supported('relayModeForcedSupported')
            ? [
                {value: 'FORCED_ON', caption: this.$t('Forced on')},
                {value: 'FORCED_OFF', caption: this.$t('Forced off')},
              ]
            : []),
          ...(supported('relayModeAutomaticSupported') ? [{value: 'AUTOMATIC', caption: this.$t('Automatic')}] : []),
        ];
      },
    },
    watch: {
      subject(newSubject, oldSubject) {
        if (newSubject?.functionId !== oldSubject?.functionId) {
          this.changeAction({});
          this.$nextTick(() => this.selectFirstActionIfOnlyOne());
        } else {
          this.updateAction();
        }
      },
      value() {
        if (this.value?.id !== this.modelValue?.id || !isEqual(this.value?.param, this.modelValue?.param)) {
          this.updateAction();
        }
      },
    },
    mounted() {
      this.updateAction();
      this.selectFirstActionIfOnlyOne();
    },
    methods: {
      faCog() {
        return faCog;
      },
      faPlay() {
        return faPlay;
      },
      faCheck() {
        return faCheck;
      },
      actionCaption,
      modeChanged() {
        delete this.param.durationSec;
        this.paramsChanged();
      },
      modeDurationChanged(value) {
        if (value === '') {
          delete this.param.durationSec;
        } else {
          this.param.durationSec = Number(value);
        }
        this.paramsChanged();
      },
      changeAction(action) {
        if (this.isDisabled) {
          return;
        }
        if (action.id === this.action?.id && this.executorMode && ChannelFunctionAction.requiresParams(action.id)) {
          return this.changeAction({}); // collapse params panel
        }
        if (this.action && this.isFullySpecified) {
          this.paramHistory[this.action.id] = {...this.param};
        }
        this.action = action;
        this.resetParams();
        if (!this.executorMode || !ChannelFunctionAction.requiresParams(this.action.id)) {
          this.updateModel();
        }
      },
      resetParams() {
        if (this.paramHistory[this.action.id]) {
          this.param = {...this.paramHistory[this.action.id]};
        } else {
          this.param = {};
        }
      },
      paramsChanged() {
        if (!this.executorMode) {
          this.$nextTick(() => this.updateModel());
        }
      },
      updateAction() {
        if (this.value?.id) {
          if (this.value.id != this.action?.id) {
            const action = this.actionsToShow.find((action) => action.id === this.value.id);
            if (action) {
              this.action = action;
              this.param = this.value.param || {};
            } else {
              this.action = {};
              this.param = {};
              this.updateModel();
            }
          } else {
            this.param = this.value.param || {};
          }
          if (!this.isFullySpecified) {
            this.param = {};
          }
        } else {
          this.action = {};
          this.param = {};
          this.selectFirstActionIfOnlyOne();
        }
      },
      selectFirstActionIfOnlyOne() {
        if (!this.executorMode && (this.actionsToShow.length === 1 || this.alwaysSelectFirstAction) && (!this.action || !this.action.id)) {
          this.action = this.actionsToShow[0];
          this.param = {};
          this.updateModel();
        }
      },
      shouldShowAction(possibleAction) {
        return this.possibleActionFilter ? this.possibleActionFilter(possibleAction) : true;
      },
      updateModel() {
        if (this.isDisabled || (this.executorMode && !this.action.id)) {
          return;
        }
        this.$emit('input', this.modelValue);
      },
      isSelected(actionId) {
        if (this.executorMode) {
          return this.executed.includes(actionId);
        } else {
          return this.action.id === actionId && this.isFullySpecified;
        }
      },
    },
  };
</script>

<style lang="scss">
  @use '../../styles/variables' as *;

  .channel-action-chooser {
    .panel-heading {
      display: flex;
      a {
        flex: 1;
      }
    }
    .btn-execute {
      display: flex;
      text-align: left;
      > span:first-child {
        flex: 1;
      }
    }
    .action-without-params {
      .panel-heading {
        border-radius: 3px;
      }
    }
    .channel-action-immediate-indicator {
      visibility: hidden;
    }
  }
</style>
