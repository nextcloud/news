import type { FeedItem } from '../types/FeedItem.ts'

import { MEDIA_TYPE, SHOW_MEDIA } from '../enums/index.ts'

type MediaOptions = Record<number, number>

/** Images with a side shorter than this are icons, buttons or tracking pixels */
const MIN_IMAGE_SIZE = 32

/** How many images of one article are tried before the feed icon is used */
const MAX_CANDIDATES = 5

/**
 * Whether an image is too small to be a useful thumbnail
 *
 * @param width image width in pixels
 * @param height image height in pixels
 */
export function isTinyImage(width: number, height: number): boolean {
	return width < MIN_IMAGE_SIZE || height < MIN_IMAGE_SIZE
}

/**
 * Returns the urls of the images in an article body, without those whose
 * size attributes mark them as tracking pixels or icons
 *
 * @param body article html
 */
export function bodyImages(body?: string | null): string[] {
	if (!body || !/<img\b/i.test(body)) {
		return []
	}
	// documents made by DOMParser are inert, so nothing is loaded here
	const images = new DOMParser().parseFromString(body, 'text/html').querySelectorAll('img')
	return [...images]
		.filter((img) => {
			const [width, height] = ['width', 'height'].map((name) => parseInt(img.getAttribute(name) ?? '', 10))
			return !isTinyImage(width, height)
		})
		.map((img) => (img.getAttribute('src') ?? '').trim())
		.filter((url) => /^https?:\/\//i.test(url))
}

/**
 * Lists the images that can be shown next to an article in the roomy list,
 * best first: the feed's thumbnail, an image enclosure, then the images in
 * the text. Only sources the user has set to "Always" in the media settings
 * are used, since the list has no place for a consent button.
 *
 * Many feeds give no image sizes, so the caller has to check the size of a
 * loaded image with isTinyImage and go on to the next one if needed.
 *
 * @param item feed item
 * @param mediaOptions the user's media settings
 */
export function itemThumbnails(item: FeedItem, mediaOptions: MediaOptions): string[] {
	const urls: string[] = []
	if (mediaOptions[MEDIA_TYPE.THUMBNAILS] === SHOW_MEDIA.ALWAYS) {
		if (item.mediaThumbnail) {
			urls.push(item.mediaThumbnail)
		}
	}
	if (mediaOptions[MEDIA_TYPE.IMAGES] === SHOW_MEDIA.ALWAYS) {
		if (item.enclosureLink && item.enclosureMime?.startsWith('image/')) {
			urls.push(item.enclosureLink)
		}
	}
	if (mediaOptions[MEDIA_TYPE.IMAGES_BODY] === SHOW_MEDIA.ALWAYS) {
		urls.push(...bodyImages(item.body))
	}
	return [...new Set(urls)].slice(0, MAX_CANDIDATES)
}
