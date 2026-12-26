import { showSuccess } from '@nextcloud/dialogs'
import { shallowMount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import ShareItem from '../../../../src/components/ShareItem.vue'
import { ShareService } from '../../../../src/dataservices/share.service'

vi.mock('@nextcloud/dialogs', () => ({
	showSuccess: vi.fn(),
}))

describe('AddFeed.vue', () => {
	'use strict'

	let wrapper: any
	beforeEach(() => {
		wrapper = shallowMount(ShareItem, {
			propsData: {
				itemId: 123,
				itemUrl: 'https://example.com/article',
				itemTitle: 'Example article',
			},
		})
	})

	describe('clickUser()', () => {
		it('should add to selected if user not selected before', () => {
			wrapper.vm.selected = []

			wrapper.vm.clickUser({ displayName: 'display', shareName: 'share' })

			expect(wrapper.vm.selected.length).toEqual(1)
		})

		it('should remove from selected if user is selected before', () => {
			wrapper.vm.selected = [{ displayName: 'display', shareName: 'share' }]

			wrapper.vm.clickUser({ displayName: 'display', shareName: 'share' })

			expect(wrapper.vm.selected.length).toEqual(0)
		})
	})

	describe('searchUsers()', () => {
		it('should call ShareService to fetch users to add to user (display) list', async () => {
			ShareService.fetchUsers = vi.fn().mockReturnValue({
				data: {
					ocs: {
						data: {
							users: [],
						},
					},
				},
			})
			wrapper.vm.userName = 'search'

			await wrapper.vm.searchUsers()

			expect(ShareService.fetchUsers).toBeCalled()
		})
	})

	describe('copyLink()', () => {
		it('should copy the article URL to the clipboard', async () => {
			const writeText = vi.fn().mockResolvedValue(undefined)
			Object.defineProperty(navigator, 'clipboard', {
				configurable: true,
				value: { writeText },
			})

			await wrapper.vm.copyLink()

			expect(writeText).toHaveBeenCalledWith('https://example.com/article')
			expect(showSuccess).toHaveBeenCalledWith('Article link copied to clipboard')
			expect(wrapper.emitted('close')).toHaveLength(1)
		})

		it('should close and notify after copying from the URL field', () => {
			wrapper.vm.onLinkCopied()

			expect(showSuccess).toHaveBeenCalledWith('Article link copied to clipboard')
			expect(wrapper.emitted('close')).toHaveLength(1)
		})
	})

	describe('shareNatively()', () => {
		it('should use the browser share API with the article URL', async () => {
			const share = vi.fn().mockResolvedValue(undefined)
			Object.defineProperty(navigator, 'share', {
				configurable: true,
				value: share,
			})

			await wrapper.vm.shareNatively()

			expect(share).toHaveBeenCalledWith({
				title: 'Example article',
				url: 'https://example.com/article',
			})
		})
	})

	describe('share()', () => {
		it('should call ShareService to share article id with backend', async () => {
			ShareService.share = vi.fn()
			wrapper.vm.selected = [{ displayName: 'display', shareName: 'share' }]

			await wrapper.vm.share()

			expect(ShareService.share).toBeCalled()

			wrapper.vm.selected = [{ displayName: 'display', shareName: 'share' }, { displayName: 'display2', shareName: 'share2' }]

			await wrapper.vm.share()

			let args = ShareService.share.mock.calls[0]
			expect(args[1]).toEqual(['share'])
			args = ShareService.share.mock.calls[1]
			expect(args[1]).toEqual(['share', 'share2'])
		})
	})
})
