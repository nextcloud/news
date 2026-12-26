import axios from '@nextcloud/axios'
import { flushPromises, mount, shallowMount } from '@vue/test-utils'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import UnreadItemsWidget from '../../../../../src/components/dashboard/UnreadItemsWidget.vue'

describe('UnreadItemsWidget.vue', () => {
	'use strict'

	const rows = [
		{ id: 12, title: 'Newest', url: 'https://example.com/newest', urlHash: 'abc' },
		{ id: 11, title: '', url: '', urlHash: 'def' },
	]

	beforeEach(() => {
		vi.useFakeTimers()
		axios.get.mockReset()
		axios.get.mockResolvedValue({ data: rows })
	})

	afterEach(() => {
		vi.useRealTimers()
	})

	it('loads the newest unread articles', async () => {
		const wrapper = shallowMount(UnreadItemsWidget)
		await flushPromises()

		expect(axios.get).toHaveBeenCalledWith(expect.stringContaining('/apps/news/dashboard/unread'))
		expect(wrapper.vm.loading).toBe(false)
		const [newest, untitled] = wrapper.vm.items
		expect(newest).toMatchObject({ id: 12, title: 'Newest', url: 'https://example.com/newest', read: false })
		expect(newest.link).toContain('/apps/news/item/')
		expect(newest.iconUrl).toContain('/apps/news/favicon/abc')
		expect(untitled.title).toBe('Untitled article')
		expect(untitled.url).toBe(untitled.link)
	})

	it('leaves middle click and ctrl and click to the browser and marks the article as read', async () => {
		const post = vi.spyOn(axios, 'post').mockResolvedValue({})
		const wrapper = mount(UnreadItemsWidget, { global: { mocks: { t: (app: string, text: string) => text } } })
		await flushPromises()
		const links = wrapper.findAll('.news-widget-item')
		expect(links[0].attributes('href')).toBe('https://example.com/newest')

		await links[0].trigger('mouseup', { button: 1 })
		expect(post).toHaveBeenLastCalledWith(expect.stringContaining('/apps/news/items/12/read'), { isRead: true })
		expect(links[0].classes()).toContain('read')

		const event = new MouseEvent('click', { bubbles: true, cancelable: true, ctrlKey: true })
		// jsdom cannot open tabs, so stop the event after the widget has seen it
		let prevented
		wrapper.element.addEventListener('click', (e: Event) => {
			prevented = e.defaultPrevented
			e.preventDefault()
		})
		links[1].element.dispatchEvent(event)
		expect(prevented).toBe(false)
		expect(post).toHaveBeenLastCalledWith(expect.stringContaining('/apps/news/items/11/read'), { isRead: true })
	})

	it('shows no items when loading fails', async () => {
		axios.get.mockRejectedValue(new Error('offline'))
		vi.spyOn(console, 'error').mockImplementation(() => {})
		const wrapper = shallowMount(UnreadItemsWidget)
		await flushPromises()

		expect(wrapper.vm.items).toEqual([])
		expect(wrapper.vm.loading).toBe(false)
	})

	it('reloads every five minutes and stops when unmounted', async () => {
		const wrapper = shallowMount(UnreadItemsWidget)
		await flushPromises()
		expect(axios.get).toHaveBeenCalledTimes(1)

		vi.advanceTimersByTime(5 * 60 * 1000)
		expect(axios.get).toHaveBeenCalledTimes(2)

		wrapper.unmount()
		vi.advanceTimersByTime(5 * 60 * 1000)
		expect(axios.get).toHaveBeenCalledTimes(2)
	})
})
