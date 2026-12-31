import { showSuccess } from '@nextcloud/dialogs'
import { shallowMount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import ShareItem from '../../../../src/components/ShareItem.vue'
import { ShareService } from '../../../../src/dataservices/share.service'

vi.mock('@nextcloud/dialogs', () => ({
	showSuccess: vi.fn(),
}))

describe('ShareItem.vue', () => {
	'use strict'

	let wrapper: any
	const mountShareItem = () => shallowMount(ShareItem, {
		propsData: {
			itemId: 123,
			itemUrl: 'https://example.com/article',
			itemTitle: 'Example article',
		},
		global: {
			stubs: {
				NcModal: {
					template: '<div><slot /></div>',
				},
			},
		},
	})

	beforeEach(() => {
		vi.mocked(showSuccess).mockReset()
		wrapper = mountShareItem()
	})

	describe('canUseNativeShare', () => {
		it('should report native sharing availability', () => {
			Object.defineProperty(navigator, 'share', {
				configurable: true,
				value: vi.fn(),
			})

			const nativeShareWrapper = shallowMount(ShareItem, {
				propsData: {
					itemId: 123,
					itemUrl: 'https://example.com/article',
				},
				global: {
					stubs: {
						NcModal: {
							template: '<div><slot /></div>',
						},
					},
				},
			})
			expect(nativeShareWrapper.vm.canUseNativeShare).toBe(true)

			Object.defineProperty(navigator, 'share', {
				configurable: true,
				value: undefined,
			})

			const unavailableShareWrapper = shallowMount(ShareItem, {
				propsData: {
					itemId: 123,
					itemUrl: 'https://example.com/article',
				},
				global: {
					stubs: {
						NcModal: {
							template: '<div><slot /></div>',
						},
					},
				},
			})
			expect(unavailableShareWrapper.vm.canUseNativeShare).toBe(false)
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
		it('should fetch and map matching users', async () => {
			ShareService.fetchUsers = vi.fn().mockResolvedValue({
				data: {
					ocs: {
						data: {
							users: [
								{ label: 'Alice Admin', value: { shareWith: 'alice' } },
								{ label: 'Bob Builder', value: { shareWith: 'bob' } },
							],
						},
					},
				},
			})
			wrapper.vm.userName = 'search'

			await wrapper.vm.searchUsers()

			expect(ShareService.fetchUsers).toHaveBeenCalledWith('search')
			expect(wrapper.vm.searching).toBe(false)
			expect(wrapper.vm.users).toEqual([
				{ displayName: 'Alice Admin', shareName: 'alice' },
				{ displayName: 'Bob Builder', shareName: 'bob' },
			])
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

		it('should use the legacy copy fallback when clipboard access is unavailable', async () => {
			Object.defineProperty(navigator, 'clipboard', {
				configurable: true,
				value: undefined,
			})
			const linkInput = wrapper.find('#article-url').element as HTMLInputElement
			const select = vi.spyOn(linkInput, 'select').mockImplementation(() => undefined)
			const execCommand = vi.fn().mockReturnValue(true)
			Object.defineProperty(document, 'execCommand', { configurable: true, value: execCommand })

			await wrapper.vm.copyLink()

			expect(select).toHaveBeenCalled()
			expect(execCommand).toHaveBeenCalledWith('copy')
			expect(showSuccess).toHaveBeenCalledWith('Article link copied to clipboard')
		})

		it('should not notify when the legacy copy fallback fails', async () => {
			Object.defineProperty(navigator, 'clipboard', {
				configurable: true,
				value: undefined,
			})
			Object.defineProperty(document, 'execCommand', {
				configurable: true,
				value: vi.fn().mockReturnValue(false),
			})

			await wrapper.vm.copyLink()

			expect(showSuccess).not.toHaveBeenCalled()
			expect(wrapper.emitted('close')).toBeUndefined()
		})

		it('should select the link field and recover after clipboard rejection', async () => {
			Object.defineProperty(navigator, 'clipboard', {
				configurable: true,
				value: { writeText: vi.fn().mockRejectedValue(new Error('denied')) },
			})
			const linkInput = wrapper.find('#article-url').element as HTMLInputElement
			const select = vi.spyOn(linkInput, 'select').mockImplementation(() => undefined)

			await wrapper.vm.copyLink()

			expect(select).toHaveBeenCalled()
			expect(showSuccess).not.toHaveBeenCalled()
		})

		it('should close and notify after copying from the URL field', () => {
			wrapper.vm.onLinkCopied()

			expect(showSuccess).toHaveBeenCalledWith('Article link copied to clipboard')
			expect(wrapper.emitted('close')).toHaveLength(1)
		})

		it('should only notify once for repeated copy events', () => {
			wrapper.vm.onLinkCopied()
			wrapper.vm.onLinkCopied()

			expect(showSuccess).toHaveBeenCalledTimes(1)
			expect(wrapper.emitted('close')).toHaveLength(1)
		})

		it('should select the article link field', () => {
			const linkInput = wrapper.find('#article-url').element as HTMLInputElement
			const select = vi.spyOn(linkInput, 'select').mockImplementation(() => undefined)

			wrapper.vm.selectLink()

			expect(select).toHaveBeenCalled()
		})
	})

	describe('shareNatively()', () => {
		it('should use the browser share API with the article URL', async () => {
			const share = vi.fn().mockResolvedValue(undefined)
			Object.defineProperty(navigator, 'share', {
				configurable: true,
				value: share,
			})
			const shareWrapper = mountShareItem()

			await shareWrapper.vm.shareNatively()

			expect(share).toHaveBeenCalledWith({
				title: 'Example article',
				url: 'https://example.com/article',
			})
		})

		it('should ignore cancellation of the native share dialog', async () => {
			Object.defineProperty(navigator, 'share', {
				configurable: true,
				value: vi.fn().mockRejectedValue({ name: 'AbortError' }),
			})
			const shareWrapper = mountShareItem()

			await expect(shareWrapper.vm.shareNatively()).resolves.toBeUndefined()
		})

		it('should surface non-cancellation native share errors', async () => {
			const error = new DOMException('Share failed', 'NotAllowedError')
			Object.defineProperty(navigator, 'share', {
				configurable: true,
				value: vi.fn().mockRejectedValue(error),
			})
			const shareWrapper = mountShareItem()

			await expect(shareWrapper.vm.shareNatively()).rejects.toBe(error)
		})

		it('should do nothing when native sharing is unavailable', async () => {
			Object.defineProperty(navigator, 'share', {
				configurable: true,
				value: undefined,
			})
			const shareWrapper = mountShareItem()

			await expect(shareWrapper.vm.shareNatively()).resolves.toBeUndefined()
		})
	})

	describe('share()', () => {
		it('should call ShareService to share article id with backend', async () => {
			ShareService.share = vi.fn()
			wrapper.vm.selected = [{ displayName: 'display', shareName: 'share' }]

			await wrapper.vm.share()

			expect(ShareService.share).toHaveBeenCalledWith(123, ['share'])
			expect(wrapper.emitted('close')).toHaveLength(1)

			wrapper.vm.selected = [{ displayName: 'display', shareName: 'share' }, { displayName: 'display2', shareName: 'share2' }]

			await wrapper.vm.share()

			let args = ShareService.share.mock.calls[0]
			expect(args[1]).toEqual(['share'])
			args = ShareService.share.mock.calls[1]
			expect(args[1]).toEqual(['share', 'share2'])
		})
	})
})
