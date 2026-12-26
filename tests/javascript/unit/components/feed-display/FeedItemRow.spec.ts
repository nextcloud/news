import { shallowMount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import FeedItemRow from '../../../../../src/components/feed-display/FeedItemRow.vue'
import { DISPLAY_MODE, ITEM_HEIGHT, MEDIA_TYPE, SHOW_MEDIA } from '../../../../../src/enums/index.ts'
import { ACTIONS, MUTATIONS } from '../../../../../src/store/index.ts'

describe('FeedItemRow.vue', () => {
	'use strict'
	let wrapper: any
	let dispatchStub: any
	let commitStub: any

	const mockItem = {
		feedId: 1,
		title: 'feed item',
		pubDate: Date.now() / 1000,
		unread: true,
	}
	const mockFeed = {
		id: 1,
	}

	beforeEach(() => {
		dispatchStub = vi.fn()
		commitStub = vi.fn()

		wrapper = shallowMount(FeedItemRow, {
			props: {
				item: mockItem,
				itemIndex: 1,
				itemCount: 1,
				fetchKey: 'all',
			},
			global: {
				mocks: {
					$store: {
						getters: {
							feeds: [mockFeed],
						},
						state: {
							feeds: [],
							folders: [],
						},
						dispatch: dispatchStub,
						commit: commitStub,
					},
				},
			},
		})
	})

	it('should initialize without expanded and without keepUnread', () => {
		expect(wrapper.vm.$props.item.keepUnread).toBeFalsy()
	})

	it('should format date to match locale', () => {
		const epoch = Date.now() // Provide an epoch timestamp
		const formattedDate = wrapper.vm.formatDate(epoch / 1000)

		expect(formattedDate).toEqual(new Date(epoch).toLocaleString(OC.getLanguage(), {
			year: 'numeric',
			month: '2-digit',
			day: '2-digit',
			hour: 'numeric',
			minute: '2-digit',
			second: '2-digit',
		}))
	})

	it('should format datetime to match international standard', () => {
		const epoch = Date.now() // Provide an epoch timestamp
		const formattedDate = wrapper.vm.formatDateISO(epoch / 1000)

		expect(formattedDate).toEqual(new Date(epoch).toISOString())
	})

	it('should calculate relative timestamp correctly', () => {
		const currentTimestamp = Date.now()
		let pastTimestamp = currentTimestamp - 1000 * 10 // 10 seconds ago

		let relativeTimestamp = wrapper.vm.formatDateRelative(pastTimestamp / 1000)

		expect(relativeTimestamp).toEqual('10 seconds ago')

		pastTimestamp = currentTimestamp - 1000 * 60 * 10 // 10 minutes ago

		relativeTimestamp = wrapper.vm.formatDateRelative(pastTimestamp / 1000)

		expect(relativeTimestamp).toEqual('10 minutes ago')

		pastTimestamp = currentTimestamp - 1000 * 3600 // 1 hour ago

		relativeTimestamp = wrapper.vm.formatDateRelative(pastTimestamp / 1000)

		expect(relativeTimestamp).toEqual('1 hour ago')
	})

	it('should retrieve feed by ID', () => {
		const feed = wrapper.vm.getFeed(mockFeed.id)

		expect(feed).toEqual(mockFeed)
	})

	describe('markRead', () => {
		it('should mark item as read when keepUnread is false', () => {
			wrapper.vm.$props.item.keepUnread = false
			wrapper.vm.markRead(wrapper.vm.$props.item)

			expect(dispatchStub).toHaveBeenCalledWith(ACTIONS.MARK_READ, {
				item: wrapper.vm.$props.item,
			})
		})

		it('should not mark item as read when keepUnread is true', () => {
			wrapper.vm.$props.item.keepUnread = true
			wrapper.vm.markRead(wrapper.vm.$props.item)

			expect(dispatchStub).not.toHaveBeenCalled()
		})
	})

	it('toggles keepUnread state', () => {
		const initialKeepUnread = wrapper.vm.$props.item.keepUnread
		wrapper.vm.toggleKeepUnread(wrapper.vm.$props.item)
		const updatedKeepUnread = wrapper.vm.$props.item.keepUnread

		expect(updatedKeepUnread).toBe(!initialKeepUnread)
	})

	it('toggles starred state', () => {
		wrapper.vm.$props.item.starred = true

		wrapper.vm.toggleStarred(wrapper.vm.$props.item)
		expect(dispatchStub).toHaveBeenCalledWith(ACTIONS.UNSTAR_ITEM, {
			item: wrapper.vm.$props.item,
		})

		wrapper.vm.$props.item.starred = false

		wrapper.vm.toggleStarred(wrapper.vm.$props.item)
		expect(dispatchStub).toHaveBeenCalledWith(ACTIONS.STAR_ITEM, {
			item: wrapper.vm.$props.item,
		})
	})

	it('should commit selected item, mark as read, and emit showDetails when clicked', async () => {
		const markReadSpy = vi.spyOn(wrapper.vm, 'markRead')

		await wrapper.trigger('click')

		expect(commitStub).toHaveBeenCalledWith(MUTATIONS.SET_SELECTED_ITEM, { id: mockItem.id, key: 'all' })
		expect(markReadSpy).toHaveBeenCalledWith(mockItem)
		expect(wrapper.emitted()).toHaveProperty('showDetails')
	})

	describe('title link', () => {
		const url = 'https://example.com/article'
		const click = async (type: string, options = {}) => {
			await wrapper.setProps({ item: { ...mockItem, keepUnread: false, url } })
			const event = new MouseEvent(type, { bubbles: true, cancelable: true, ...options })
			wrapper.find('.title-link').element.dispatchEvent(event)
			return event
		}

		it('opens the article in the app with a plain click', async () => {
			const event = await click('click')
			expect(event.defaultPrevented).toBe(true)
			expect(wrapper.emitted()).toHaveProperty('showDetails')
		})

		it.each([
			['a middle click', 'mouseup', { button: 1 }],
			['ctrl and click', 'click', { ctrlKey: true }],
			['cmd and click', 'click', { metaKey: true }],
			['shift and click', 'click', { shiftKey: true }],
		])('leaves %s to the browser and marks the article as read', async (name, type, options) => {
			const event = await click(type, options)
			expect(wrapper.find('.title-link').attributes('href')).toBe(url)
			expect(event.defaultPrevented).toBe(false)
			expect(wrapper.emitted()).not.toHaveProperty('showDetails')
			expect(dispatchStub).toHaveBeenCalledWith(ACTIONS.MARK_READ, { item: expect.objectContaining({ url }) })
		})
	})

	it('should set showShareMenu to false', () => {
		wrapper.vm.showShareMenu = true

		wrapper.vm.closeShareMenu()
		expect(wrapper.vm.showShareMenu).toEqual(false)
	})

	it('should open the share menu with the article URL and title', () => {
		const item = {
			...mockItem,
			id: 123,
			url: 'https://example.com/article',
			title: 'Example article',
		}

		wrapper.vm.openShareMenu(item)

		expect(wrapper.vm.shareItem).toBe(123)
		expect(wrapper.vm.shareUrl).toBe('https://example.com/article')
		expect(wrapper.vm.shareTitle).toBe('Example article')
		expect(wrapper.vm.showShareMenu).toBe(true)
	})

	describe('roomy display mode', () => {
		const mountRoomy = (item: object) => shallowMount(FeedItemRow, {
			props: { item, itemIndex: 1, itemCount: 1, fetchKey: 'all' },
			global: {
				mocks: {
					$store: {
						getters: {
							feeds: [{ id: 1, title: 'Swedroid' }],
							displaymode: DISPLAY_MODE.ROOMY,
							mediaOptions: { [MEDIA_TYPE.THUMBNAILS]: SHOW_MEDIA.ALWAYS, [MEDIA_TYPE.IMAGES_BODY]: SHOW_MEDIA.ALWAYS },
						},
						state: { feeds: [], folders: [] },
						dispatch: vi.fn(),
						commit: vi.fn(),
					},
				},
			},
		})

		it('shows the first body image, the feed title and uses the roomy height', () => {
			const roomy = mountRoomy({ ...mockItem, body: '<p><img src="https://example.com/pic.webp"></p>' })
			expect(roomy.classes()).toContain('roomy')
			expect(roomy.find('img.thumbnail').attributes('src')).toBe('https://example.com/pic.webp')
			expect(roomy.find('.feed-title').text()).toBe('Swedroid')
			expect(roomy.vm.itemHeight).toBe(ITEM_HEIGHT.ROOMY)
		})

		it('skips images that turn out to be tiny or broken', async () => {
			const roomy = mountRoomy({ ...mockItem, body: '<img src="https://example.com/tweet.png"><img src="https://example.com/gone.jpg"><img src="https://example.com/photo.jpg">' })
			const load = async (naturalWidth: number, naturalHeight: number) => {
				const img = roomy.find('img.thumbnail')
				Object.defineProperties(img.element, { naturalWidth: { value: naturalWidth }, naturalHeight: { value: naturalHeight } })
				await img.trigger('load')
			}

			await load(56, 20)
			expect(roomy.find('img.thumbnail').attributes('src')).toBe('https://example.com/gone.jpg')
			expect(roomy.find('.thumbnail-container .favicon').exists()).toBe(true)

			await roomy.find('img.thumbnail').trigger('error')
			expect(roomy.find('img.thumbnail').attributes('src')).toBe('https://example.com/photo.jpg')

			await load(406, 232)
			expect(roomy.find('img.thumbnail').classes()).toContain('loaded')
			expect(roomy.find('.thumbnail-container .favicon').exists()).toBe(false)
		})

		it('uses the feed icon when every image is tiny', async () => {
			const roomy = mountRoomy({ ...mockItem, body: '<img src="https://example.com/tweet.png">' })
			await roomy.find('img.thumbnail').trigger('load')
			expect(roomy.find('img.thumbnail').exists()).toBe(false)
			expect(roomy.find('.thumbnail-container .favicon').exists()).toBe(true)
		})

		it('falls back to the feed icon when there is no image', async () => {
			const roomy = mountRoomy({ ...mockItem, body: '<p>text</p>' })
			expect(roomy.find('img.thumbnail').exists()).toBe(false)
			expect(roomy.find('.thumbnail-container .favicon').exists()).toBe(true)
		})
	})
})
