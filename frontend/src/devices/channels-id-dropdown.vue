<template>
  <channels-dropdown
    :value="channel"
    :params="params"
    :hide-none="hideNone"
    :choose-prompt-i18n="choosePromptI18n"
    :disabled="disabled"
    :filter="filter"
    :sort="sort"
    @update="availableChannelsChanged"
    @input="channelChanged"
  ></channels-dropdown>
  <div v-if="channelUnavailable" class="text-warning small" role="alert">
    {{ $t('Selected channel is unavailable. You can clear the selection.') }} (ID{{ value }})
    <button v-if="!disabled && !hideNone" type="button" class="btn btn-default btn-sm" @click="clearUnavailableChannel">
      {{ $t('Clear selection') }}
    </button>
  </div>
</template>

<script>
  import ChannelsDropdown from './channels-dropdown.vue';
  import {api} from '@/api/api.js';

  export default {
    components: {ChannelsDropdown},
    props: ['value', 'params', 'hideNone', 'choosePromptI18n', 'disabled', 'filter', 'sort'],
    data() {
      return {
        channel: undefined,
        requestVersion: 0,
        channelUnavailable: false,
        channelDetailsUnavailable: false,
      };
    },
    watch: {
      value() {
        this.updateChannel();
      },
    },
    mounted() {
      this.updateChannel();
    },
    methods: {
      updateChannel() {
        const requestVersion = ++this.requestVersion;
        if (this.value) {
          const requestedId = this.value;
          this.channel = {id: requestedId};
          this.channelUnavailable = false;
          this.channelDetailsUnavailable = false;
          api
            .get(`channels/${requestedId}`)
            .then((response) => {
              if (this.requestVersion === requestVersion && this.value === requestedId) {
                this.channel = response.body;
                this.channelDetailsUnavailable = false;
                this.emitChannel();
              }
            })
            .catch(() => {
              if (this.requestVersion === requestVersion && this.value === requestedId) {
                this.channel = {id: requestedId};
                this.channelDetailsUnavailable = true;
                this.channelUnavailable = true;
              }
            });
        } else {
          this.channel = undefined;
          this.channelUnavailable = false;
          this.channelDetailsUnavailable = false;
          this.emitChannel();
        }
      },
      channelChanged(channel) {
        ++this.requestVersion;
        this.channel = channel;
        this.channelUnavailable = false;
        this.channelDetailsUnavailable = false;
        this.$nextTick(() => {
          this.$emit('input', this.channel?.id || 0);
          this.emitChannel();
        });
      },
      availableChannelsChanged(channels) {
        this.channelUnavailable = this.channelDetailsUnavailable || (!!this.channel?.id && !channels.some((candidate) => candidate.id === this.channel.id));
      },
      emitChannel() {
        this.$emit('channelChanged', this.channel);
      },
      clearUnavailableChannel() {
        ++this.requestVersion;
        this.channel = undefined;
        this.channelUnavailable = false;
        this.channelDetailsUnavailable = false;
        this.$emit('input', 0);
        this.emitChannel();
      },
    },
  };
</script>
