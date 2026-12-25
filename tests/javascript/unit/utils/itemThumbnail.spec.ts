import { describe, expect, it } from 'vitest'
import { MEDIA_TYPE, SHOW_MEDIA } from '../../../../src/enums/index.ts'
import { bodyImages, isTinyImage, itemThumbnails } from '../../../../src/utils/itemThumbnail.ts'

const always = {
	[MEDIA_TYPE.THUMBNAILS]: SHOW_MEDIA.ALWAYS,
	[MEDIA_TYPE.IMAGES]: SHOW_MEDIA.ALWAYS,
	[MEDIA_TYPE.IMAGES_BODY]: SHOW_MEDIA.ALWAYS,
	[MEDIA_TYPE.IFRAMES_BODY]: SHOW_MEDIA.ALWAYS,
}

describe('bodyImages', () => {
	it('returns nothing without body or images', () => {
		expect(bodyImages(null)).toEqual([])
		expect(bodyImages('<p>text only</p>')).toEqual([])
	})

	it('returns the images in order and decodes entities', () => {
		const body = '<p><img class="x" src="https://example.com/a.webp?w&#61;1&amp;h&#61;2"></p><img src="https://example.com/b.jpg">'
		expect(bodyImages(body)).toEqual(['https://example.com/a.webp?w=1&h=2', 'https://example.com/b.jpg'])
	})

	it('skips tracking pixels and non http sources', () => {
		const body = '<img src="https://t.example.com/p.gif" width="1" height="1"><img src="data:image/png;base64,AA"><img src=\'https://example.com/real.png\' width="600">'
		expect(bodyImages(body)).toEqual(['https://example.com/real.png'])
	})
})

describe('isTinyImage', () => {
	it('rejects share buttons and accepts pictures', () => {
		expect(isTinyImage(56, 20)).toBe(true)
		expect(isTinyImage(406, 232)).toBe(false)
	})
})

describe('itemThumbnails', () => {
	const body = '<img src="https://example.com/body.jpg">'

	it('lists the feed thumbnail, then an image enclosure, then the body', () => {
		const item = { mediaThumbnail: 'https://example.com/t.jpg', enclosureLink: 'https://example.com/e.jpg', enclosureMime: 'image/jpeg', body } as any
		expect(itemThumbnails(item, always)).toEqual(['https://example.com/t.jpg', 'https://example.com/e.jpg', 'https://example.com/body.jpg'])
		expect(itemThumbnails({ enclosureLink: 'https://example.com/e.mp3', enclosureMime: 'audio/mpeg', body } as any, always)).toEqual(['https://example.com/body.jpg'])
	})

	it('follows the enclosure image setting for enclosures', () => {
		const item = { mediaThumbnail: 'https://example.com/t.jpg', enclosureLink: 'https://example.com/e.jpg', enclosureMime: 'image/jpeg' } as any
		expect(itemThumbnails(item, { ...always, [MEDIA_TYPE.IMAGES]: SHOW_MEDIA.NEVER })).toEqual(['https://example.com/t.jpg'])
		expect(itemThumbnails(item, { ...always, [MEDIA_TYPE.THUMBNAILS]: SHOW_MEDIA.NEVER })).toEqual(['https://example.com/e.jpg'])
	})

	it('only uses sources set to always', () => {
		const item = { mediaThumbnail: 'https://example.com/t.jpg', body } as any
		expect(itemThumbnails(item, { ...always, [MEDIA_TYPE.THUMBNAILS]: SHOW_MEDIA.ASK })).toEqual(['https://example.com/body.jpg'])
		expect(itemThumbnails(item, { ...always, [MEDIA_TYPE.THUMBNAILS]: SHOW_MEDIA.NEVER, [MEDIA_TYPE.IMAGES_BODY]: SHOW_MEDIA.ASK })).toEqual([])
	})
})
