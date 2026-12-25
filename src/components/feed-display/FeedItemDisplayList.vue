<template>
	<div class="feed-item-display-list">
		<div class="header">
			<div class="header-content">
				<div class="header-text">
					{{ listName }}
				</div>
				<NcCounterBubble v-if="listCount > 0" class="header-counter" :count="listCount" />
			</div>
			<NcButton
				v-if="showReadToggle"
				class="header-button"
				:title="t('news', 'Show read articles')"
				:aria-label="t('news', 'Show read articles')"
				:aria-pressed="showAll"
				:variant="showAll ? 'secondary' : 'tertiary'"
				@click="setShowAll(!showAll)">
				<template #icon>
					<EyeCheckIcon :size="20" />
				</template>
			</NcButton>
			<NcButton
				v-if="showMarkRead && listCount > 0"
				class="header-button"
				:title="t('news', 'Mark all as read')"
				:aria-label="t('news', 'Mark all as read')"
				variant="tertiary"
				@click="markRead">
				<template #icon>
					<CheckAllIcon :size="20" />
				</template>
			</NcButton>
			<NcButton
				v-if="!isMobile"
				class="header-button"
				:title="t('news', 'Refresh list')"
				variant="tertiary"
				@click="refreshApp">
				<template #icon>
					<RefreshIcon :size="20" />
				</template>
			</NcButton>
			<NcButton
				v-if="!isMobile && !screenReaderMode"
				class="header-button"
				:title="splitModeOff ? t('news', 'Open article pane') : t('news', 'Close article pane')"
				:aria-label="splitModeOff ? t('news', 'Open article pane') : t('news', 'Close article pane')"
				variant="tertiary"
				@click="toggleArticlePane">
				<template #icon>
					<DockBottomIcon v-if="paneSplitMode === SPLIT_MODE.HORIZONTAL" :size="20" />
					<DockRightIcon v-else :size="20" />
				</template>
			</NcButton>
		</div>
		<div class="feed-item-display-container">
			<VirtualScroll
				ref="virtualScroll"
				:fetchKey="fetchKey"
				@loadMore="fetchMore()">
				<template v-if="items && items.length > 0">
					<template v-for="(item, index) in items">
						<FeedItemDisplay
							v-if="screenReaderMode"
							:key="item.id"
							:ref="'feedItemRow' + item.id"
							:itemCount="items.length"
							:itemIndex="index + 1"
							:item="item"
							:fetchKey="fetchKey"
							:class="{ active: selectedItem && selectedItem.id === item.id }" />
						<FeedItemRow
							v-else
							:key="item.id"
							:ref="'feedItemRow' + item.id"
							:itemCount="items.length"
							:itemIndex="index + 1"
							:item="item"
							:fetchKey="fetchKey"
							:class="{ active: selectedItem && selectedItem.id === item.id }"
							@showDetails="showDetails" />
					</template>
				</template>
			</VirtualScroll>
		</div>
	</div>
</template>

<script lang="ts">
import type { FeedItem } from '../../types/FeedItem.ts'

import { getBuilder } from '@nextcloud/browser-storage'
import { showError } from '@nextcloud/dialogs'
import { useHotKey } from '@nextcloud/vue/composables/useHotKey'
import { useIsMobile } from '@nextcloud/vue/composables/useIsMobile'
import { useSwipe } from '@vueuse/core'
import { defineComponent } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcCounterBubble from '@nextcloud/vue/components/NcCounterBubble'
import CheckAllIcon from 'vue-material-design-icons/CheckAll.vue'
import DockBottomIcon from 'vue-material-design-icons/DockBottom.vue'
import DockRightIcon from 'vue-material-design-icons/DockRight.vue'
import EyeCheckIcon from 'vue-material-design-icons/EyeCheck.vue'
import RefreshIcon from 'vue-material-design-icons/Refresh.vue'
import FeedItemDisplay from './FeedItemDisplay.vue'
import FeedItemRow from './FeedItemRow.vue'
import VirtualScroll from './VirtualScroll.vue'
import { DISPLAY_MODE, SPLIT_MODE } from '../../enums/index.ts'
import { ACTIONS, MUTATIONS } from '../../store/index.ts'
import { saveUserSetting } from '../../utils/userSetting.ts'

const browserStorage = getBuilder('nextcloud-news').persist().build()

export default defineComponent({
	components: {
		VirtualScroll,
		FeedItemDisplay,
		FeedItemRow,
		NcButton,
		NcCounterBubble,
		CheckAllIcon,
		DockBottomIcon,
		DockRightIcon,
		EyeCheckIcon,
		RefreshIcon,
	},

	props: {
		/**
		 * The items loaded for this view
		 */
		items: {
			type: Array<FeedItem>,
			required: true,
		},

		/**
		 * The name of the view e.g. all, unread, feed-10
		 */
		fetchKey: {
			type: String,
			required: true,
		},

		/**
		 * The name of the list
		 */
		listName: {
			type: String,
			required: true,
		},

		/**
		 * The counter value of the list
		 */
		listCount: {
			type: Number,
			required: true,
		},

		/**
		 * Show a button in the header that marks the whole list as read
		 */
		showMarkRead: {
			type: Boolean,
			required: false,
			default: false,
		},

		/**
		 * Show a button in the header that shows or hides read articles
		 */
		showReadToggle: {
			type: Boolean,
			required: false,
			default: false,
		},
	},

	emits: {
		loadMore: () => true,
		markRead: () => true,
		showDetails: () => true,
	},

	setup() {
		return {
			isMobile: useIsMobile(),
		}
	},

	data() {
		return {
			selectedItem: undefined as FeedItem | undefined,
			swiping: {},
			SPLIT_MODE,
		}
	},

	computed: {
		getSelectedItem() {
			return this.$store.getters.selected
		},

		syncNeeded() {
			return this.$store.state.items.syncNeeded
		},

		lastItemLoaded() {
			return this.$store.state.items.lastItemLoaded[this.fetchKey]
		},

		isLoading() {
			return this.$store.getters.loading
		},

		screenReaderMode() {
			return this.$store.getters.displaymode === DISPLAY_MODE.SCREENREADER
		},

		showAll() {
			return this.$store.getters.showAll
		},

		splitModeOff() {
			return this.$store.getters.splitmode === SPLIT_MODE.OFF
		},

		// the split mode in use, or the one to go back to while the pane is closed
		paneSplitMode() {
			if (!this.splitModeOff) {
				return this.$store.getters.splitmode
			}
			return browserStorage.getItem('news.pane-split-mode') === SPLIT_MODE.HORIZONTAL
				? SPLIT_MODE.HORIZONTAL
				: SPLIT_MODE.VERTICAL
		},
	},

	watch: {
		async syncNeeded(needSync) {
			if (!this.isLoading && needSync) {
				await this.$store.dispatch(ACTIONS.FETCH_FEEDS)
			}
		},

		getSelectedItem(newVal) {
			this.selectedItem = newVal
		},

		// reset scroll position on item reset
		lastItemLoaded(newVal) {
			if (newVal === undefined) {
				this.$refs.virtualScroll.scrollTop = 0
			}
		},
	},

	created() {
		// create shortcuts
		useHotKey('r', this.refreshApp)
		useHotKey('a', this.markRead, { shift: true })
		useHotKey(['s', 'l', 'i'], this.toggleStarred)
		useHotKey('u', this.toggleRead)
		useHotKey('o', this.openUrl)
		// use e/Enter only when split mode is off
		if (this.splitModeOff && !this.screenReaderMode) {
			useHotKey('e', this.showDetails)
			useHotKey('Enter', this.showDetails)
		}
	},

	mounted() {
		this.swiping = useSwipe(this.$el, {
			onSwipeEnd: this.handleSwipe,
		})
	},

	methods: {
		/**
		 * handle the swipe event
		 *
		 * @param {TouchEvent} e The touch event
		 * @param {import('@vueuse/core').SwipeDirection} direction The swipe direction of the event
		 */
		handleSwipe(e, direction) {
			const minSwipeY = 70
			const touchZone = 300
			if (Math.abs(this.swiping.lengthY) > minSwipeY) {
				if (this.swiping.coordsStart.y < (touchZone / 2) && direction === 'down') {
					this.refreshApp()
				}
			}
		},

		/**
		 * reset item states and sync feed counters
		 */
		async refreshApp() {
			this.$refs.virtualScroll.scrollTop = 0
			this.$refs.virtualScroll._seenItems = new Map()
			// remove all loaded items
			this.$store.commit(MUTATIONS.RESET_ITEM_STATES)
			// refetch feeds
			await this.$store.dispatch(ACTIONS.FETCH_FEEDS)
		},

		/**
		 * show or hide read articles and remember the choice
		 *
		 * @param {boolean} value True to show read articles
		 */
		async setShowAll(value) {
			this.$store.commit(MUTATIONS.RESET_ITEM_STATES)
			await this.changeSetting('showAll', value)
		},

		fetchMore() {
			this.$emit('loadMore')
		},

		markRead() {
			this.$emit('markRead')
		},

		showDetails() {
			this.$emit('showDetails')
		},

		getScrollTop(): number {
			return this.$refs.virtualScroll.scrollTop
		},

		setScrollTop(scrollTop: number) {
			this.$refs.virtualScroll.scrollTop = scrollTop
		},

		/**
		 * close the article pane, or open it where it was before
		 */
		async toggleArticlePane() {
			const splitMode = this.paneSplitMode
			if (!this.splitModeOff) {
				browserStorage.setItem('news.pane-split-mode', splitMode)
			}
			await this.changeSetting('splitmode', this.splitModeOff ? splitMode : SPLIT_MODE.OFF)
		},

		async changeSetting(key, value) {
			this.$store.commit(key, { value })
			try {
				await saveUserSetting(key, value)
			} catch {
				showError(t('news', 'Unable to update news config'))
			}
		},

		scrollToItem(currentIndex) {
			this.$refs.virtualScroll.scrollToItem(currentIndex)
		},

		toggleStarred(): void {
			const item = this.selectedItem
			if (item) {
				this.$store.dispatch(item.starred ? ACTIONS.UNSTAR_ITEM : ACTIONS.STAR_ITEM, { item })
			}
		},

		toggleRead(): void {
			const item = this.selectedItem
			if (!item) {
				return
			}
			if (!item.keepUnread && item.unread) {
				this.$store.dispatch(ACTIONS.MARK_READ, { item })
			} else {
				this.$store.dispatch(ACTIONS.MARK_UNREAD, { item })
			}
		},

		openUrl(): void {
			const item = this.selectedItem
			// Open the item url in a new tab
			if (item && item.url) {
				window.open(item.url, '_blank')
			}
		},
	},
})
</script>

<style scoped>
	.feed-item-display-list {
		display: flex;
		flex-direction: column;
		overflow-y: hidden;
		height: 100%;
	}

	.virtual-scroll {
		border-top: 1px solid var(--color-border);
		width: 100%;
	}

	.feed-item-display-container {
		display: flex;
		height: 100%;
		overflow-y: hidden;
	}

	@media only screen and (min-width: 320px) {
		.virtual-scroll {
			flex: 1 1.2 auto;
		}

		.feed-item-display-container {
			flex-direction: column;
		}
	}

	@media only screen and (min-width: 768px) {
		.feed-item-display-container {
			flex-direction: row;
		}
	}

	.header {
		height: 54px;
		min-height: 54px;
		display: flex;
		align-items: center;
		justify-content: space-between;
		gap: 8px;
		min-width: 0;
		margin-inline-start: 44px;
		margin-inline-end: 10px;
	}

	.header-content {
		display: flex;
		align-items: center;
		min-width: 0;
		flex: 1;
		overflow: hidden;
		white-space: nowrap;
	}

	.header-text {
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
		flex-shrink: 1;
		margin-inline-end: 6px;
	}

	.header-counter {
		flex-shrink: 0;
	}

	.header-button {
		flex-shrink: 0;
	}

</style>
