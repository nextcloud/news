/**
 * Resolve a public Tensorust watch link. Its client-rendered dashboard has
 * no static RSS alternate for the selected watch or its change filters.
 *
 * @param address The address from the subscription form
 */
export function watchFeedUrl(address: string): string {
	if (!address.startsWith('https://tools.tensorust.com/research-watches?')) {
		return address
	}

	const { searchParams } = new URL(address)
	const id = searchParams.get('id')
	if (!id || searchParams.has('distribution') || searchParams.getAll('id').length !== 1 || !/^(?:us-software-jobs|nasa-posts|w-[a-f0-9]{32})$/.test(id)) {
		return address
	}

	// Rebuild the same-origin subscription from public filters alone. Never
	// persist referrers, checkout state or a cursor in the scheduled RSS URL.
	const feed = new URL('https://tools.tensorust.com/watches/' + id)
	feed.searchParams.set('format', 'rss')
	const kind = searchParams.get('kind')
	if (kind === 'new' || kind === 'updated') {
		feed.searchParams.set('kind', kind)
	}
	const minimum = searchParams.get('min_interactions')
	if (id !== 'us-software-jobs' && kind !== 'new' && minimum && /^\d{1,10}$/.test(minimum) && Number(minimum) > 0 && Number(minimum) <= 1e9) {
		feed.searchParams.set('min_interactions', String(Number(minimum)))
	}

	return feed.href
}
