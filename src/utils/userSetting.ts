import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

/**
 * Saves a setting of the current user on the server
 *
 * @param key name of the setting
 * @param value new value, booleans are stored as '1' and '0'
 */
export function saveUserSetting(key: string, value: string | boolean) {
	const url = generateOcsUrl('/apps/provisioning_api/api/v1/config/users/{appId}/{key}', { appId: 'news', key })
	return axios.post(url, {
		configValue: typeof value === 'boolean' ? (value ? '1' : '0') : value,
	})
}
