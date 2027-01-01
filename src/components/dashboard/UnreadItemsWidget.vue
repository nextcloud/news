<template>
	<NcDashboardWidget
		:items="items"
		:loading="loading"
		:showMoreUrl="showMoreUrl"
		:showMoreLabel="t('news', 'Show all unread articles')"
		:emptyContentMessage="t('news', 'No unread articles')">
		<template #default="{ item }">
			<a
				class="news-widget-item"
				:class="{ read: item.read }"
				target="_blank"
				rel="noreferrer"
				:href="item.url"
				:title="item.title"
				@click.middle="markRead(item)"
				@click="open($event, item)">
				<img
					class="news-widget-item__icon"
					:src="item.iconUrl"
					alt=""
					loading="lazy">
				<span class="news-widget-item__title">{{ item.title }}</span>
			</a>
		</template>
	</NcDashboardWidget>
</template>

<script lang="ts">
import axios from '@nextcloud/axios'
import { translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { defineComponent } from 'vue'
import NcDashboardWidget from '@nextcloud/vue/components/NcDashboardWidget'
import { API_ROUTES } from '../../types/ApiRoutes.ts'

export const WIDGET_ID = 'news-unread-articles'

const RELOAD_INTERVAL = 5 * 60 * 1000

type WidgetItem = {
	id: number
	title: string
	link: string
	url: string
	iconUrl: string
	read: boolean
}

export default defineComponent({
	name: 'UnreadItemsWidget',
	components: {
		NcDashboardWidget,
	},

	data() {
		return {
			items: [] as WidgetItem[],
			loading: true,
			timer: undefined as number | undefined,
		}
	},

	computed: {
		showMoreUrl(): string {
			return generateUrl('/apps/news/unread')
		},
	},

	mounted() {
		this.fetchItems()
		this.timer = window.setInterval(this.fetchItems, RELOAD_INTERVAL)
	},

	unmounted() {
		window.clearInterval(this.timer)
	},

	methods: {
		async fetchItems(): Promise<void> {
			try {
				const response = await axios.get(generateUrl('/apps/news/dashboard/unread'))
				this.items = response.data.map(({ id, title, url, urlHash }) => {
					const link = generateUrl('/apps/news/item/{id}', { id })
					return {
						id,
						title: title || t('news', 'Untitled article'),
						link,
						url: /^https?:/i.test(url) ? url : link,
						iconUrl: API_ROUTES.FAVICON + '/' + urlHash,
						read: false,
					}
				})
			} catch (error) {
				console.error('Failed to load unread articles', error)
				this.items = []
			} finally {
				this.loading = false
			}
		},

		/**
		 * The items link to the website, so that the browser can open it in a
		 * new tab or window. A plain click opens the article in the app.
		 *
		 * @param event The click event
		 * @param item The clicked item
		 */
		open(event: MouseEvent, item: WidgetItem): void {
			if (event.ctrlKey || event.metaKey || event.shiftKey) {
				this.markRead(item)
			} else {
				event.preventDefault()
				window.location.href = item.link
			}
		},

		// The item stays in the list until the next reload, so nothing moves under the pointer
		markRead(item: WidgetItem): void {
			item.read = true
			axios.post(`${API_ROUTES.ITEMS}/${item.id}/read`, { isRead: true })
				.catch((error) => console.error('Failed to mark the article as read', error))
		},
	},
})
</script>

<style scoped>
.news-widget-item {
	display: flex;
	align-items: center;
	gap: 12px;
	padding: 8px;
	border-radius: var(--border-radius-large, 8px);
	color: var(--color-main-text);
}

.news-widget-item:hover,
.news-widget-item:focus-visible {
	background-color: var(--color-background-hover);
}

.news-widget-item__icon {
	flex: 0 0 32px;
	width: 32px;
	height: 32px;
	border-radius: var(--border-radius, 4px);
	object-fit: contain;
}

.news-widget-item__title {
	min-width: 0;
	font-weight: bold;
	line-height: 20px;
	overflow: hidden;
	display: -webkit-box;
	-webkit-line-clamp: 2;
	line-clamp: 2;
	-webkit-box-orient: vertical;
}

.news-widget-item.read .news-widget-item__title {
	font-weight: normal;
}
</style>
