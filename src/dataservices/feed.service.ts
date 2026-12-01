import type { AxiosResponse } from '@nextcloud/axios'
import type { FEED_ORDER, FEED_UPDATE_MODE } from '../enums/index.ts'

import axios from '@nextcloud/axios'
import { API_ROUTES } from '../types/ApiRoutes.ts'

export class FeedService {
	/**
	 * Retrieves all Feed info from the Nextcloud News backend
	 *
	 * @return Feed info stored in array property data.feeds
	 */
	static fetchAllFeeds(): Promise<AxiosResponse> {
		return axios.get(API_ROUTES.FEED)
	}

	/**
	 * Attempts to add a feed to the Nextcloud News backend
	 * NOTE: this can fail if feed URL is not resolvable
	 *
	 * @param param0 Data for the feed
	 * @param param0.url {String} url of the feed to add
	 * @param param0.folderId {number} id number of folder to add feed to
	 * @param param0.autoDiscover {boolean} use auto-discover when adding feed
	 * @param param0.user {String} http auth username required for accessing feed
	 * @param param0.password {String} http auth password required for accessing feed
	 * @return Feed info stored in data.feeds[0] property
	 */
	static addFeed({ url, folderId, autoDiscover, user, password }: { url: string, folderId: number, autoDiscover: boolean, user?: string, password?: string }): Promise<AxiosResponse> {
		return axios.post(API_ROUTES.FEED, {
			url,
			parentFolderId: folderId,
			title: null, // TODO: let user define feed title on create?
			user: user || null,
			password: password || null,
			fullDiscover: autoDiscover,
		})
	}

	/**
	 * Marks all items in feed, started with highestReadId
	 *
	 * @param param0 Data for the feed
	 * @param param0.feedId {Number} ID number of feed to mark items as read
	 * @param param0.highestItemId {Number} ID number of the (most recent?) feed item to mark as read (all older items will be marked as read)
	 * @return Updated feed info (unreadCount = 0) stored in data.feeds[0] property
	 */
	static markRead({ feedId, highestItemId }: { feedId: number, highestItemId: number }): Promise<AxiosResponse> {
		return axios.post(API_ROUTES.FEED + `/${feedId}/read`, {
			highestItemId,
		})
	}

	/**
	 * Update a feeds properties
	 *
	 * @param param0 Data for the feed
	 * @param param0.feedId {Number} ID number of feed to update
	 * @param param0.pinned {Boolean} should be pinned (true) or not pinned (flse)
	 * @param param0.ordering {FEED_ORDER} sets feed order (0 = NEWEST, 1 = OLDEST, 2 = DEFAULT)
	 * @param param0.fullTextEnabled {Boolean} should be full text be enabled (true) or not (flse)
	 * @param param0.updateMode {FEED_UPDATE_MODE} sets updateMode (0 = SILENT, 1 = NORMAL)
	 * @param param0.preventUpdate {boolean} enable/disable feed sync
	 * @param param0.title {String} title of feed to display
	 * @param param0.maxUnreadAge {Number} maximum unread article age in days, or zero to disable
	 * @return Null value is returned on success
	 */
	static updateFeed({ feedId, pinned, ordering, fullTextEnabled, updateMode, preventUpdate, title, maxUnreadAge }: { feedId: number, pinned?: boolean, ordering?: FEED_ORDER, fullTextEnabled?: boolean, updateMode?: FEED_UPDATE_MODE, preventUpdate?: boolean, title?: string, maxUnreadAge?: number }): Promise<AxiosResponse> {
		return axios.patch(API_ROUTES.FEED + `/${feedId}`, {
			pinned,
			ordering,
			fullTextEnabled,
			updateMode,
			preventUpdate,
			title,
			maxUnreadAge,
		})
	}

	/**
	 * Move a feed to a different folder
	 *
	 * @param param0 Data for the feed
	 * @param param0.feedId {Number} ID number of feed to update
	 * @param param0.folderId {Number} ID number of folder to move feed to
	 * @return Null value is returned on success
	 */
	static moveFeed({ feedId, folderId }: { feedId: number, folderId: number }): Promise<AxiosResponse> {
		return axios.patch(API_ROUTES.FEED + `/${feedId}`, {
			folderId,
		})
	}

	/**
	 * Deletes a feed
	 *
	 * @param param0 Data for the feed
	 * @param param0.feedId {Number} ID number of feed to delete
	 * @return Null value is returned on success
	 */
	static deleteFeed({ feedId }: { feedId: number }): Promise<AxiosResponse> {
		return axios.delete(API_ROUTES.FEED + `/${feedId}`)
	}

	/**
	 * Get the filter for a feed
	 *
	 * @param param0 Data for the feed
	 * @param param0.feedId {Number} ID number of feed
	 * @return Filter object
	 */
	static getFilter({ feedId }: { feedId: number }): Promise<AxiosResponse> {
		return axios.get(API_ROUTES.FEED + `/${feedId}/filter`)
	}

	/**
	 * Save a filter for a feed
	 *
	 * @param param0 Data for the filter
	 * @param param0.feedId {Number} ID number of feed
	 * @param param0.titleKeywords {String} Comma-separated keywords for title filtering
	 * @param param0.bodyKeywords {String} Comma-separated keywords for body filtering
	 * @param param0.urlKeywords {String} Comma-separated keywords for URL filtering
	 * @return Filter object
	 */
	static saveFilter({ feedId, titleKeywords, bodyKeywords, urlKeywords }: { feedId: number, titleKeywords?: string, bodyKeywords?: string, urlKeywords?: string }): Promise<AxiosResponse> {
		return axios.post(API_ROUTES.FEED + `/${feedId}/filter`, {
			titleKeywords: titleKeywords || '',
			bodyKeywords: bodyKeywords || '',
			urlKeywords: urlKeywords || '',
		})
	}

	/**
	 * Delete the filter for a feed
	 *
	 * @param param0 Data for the feed
	 * @param param0.feedId {Number} ID number of feed
	 * @return Null value is returned on success
	 */
	static deleteFilter({ feedId }: { feedId: number }): Promise<AxiosResponse> {
		return axios.delete(API_ROUTES.FEED + `/${feedId}/filter`)
	}
}
