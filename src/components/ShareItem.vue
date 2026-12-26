<template>
	<NcModal @close="$emit('close')">
		<div id="share-item">
			<section class="article-link">
				<label for="article-url">{{ t('news', 'Article link') }}</label>
				<div class="article-link-row">
					<input
						id="article-url"
						ref="linkInput"
						:value="itemUrl"
						type="text"
						readonly
						@copy="onLinkCopied"
						@click="selectLink">
					<NcButton
						variant="secondary"
						:aria-label="t('news', 'Copy article link')"
						@click="copyLink">
						{{ t('news', 'Copy') }}
					</NcButton>
				</div>
			</section>

			<NcButton
				v-if="canUseNativeShare"
				class="native-share"
				:wide="true"
				variant="secondary"
				@click="shareNatively">
				{{ t('news', 'Share article') }}
			</NcButton>

			<details class="user-share">
				<summary>{{ t('news', 'Share with a user') }}</summary>
				<form name="feedform">
					<fieldset>
						<input
							v-model="userName"
							type="text"
							:placeholder="t('news', 'User Name')"
							name="user"
							pattern="[^\s]+"
							required
							autocomplete="off"
							@keyup="debounceSearchUsers()">

						<div class="user-bubble-container">
							<NcLoadingIcon v-if="searching" />
							<NcUserBubble
								v-for="user in users"
								v-else-if="!searching"
								:key="user.shareName"
								:size="30"
								:displayName="user.displayName"
								:primary="selected.map((val) => { return val.shareName }).includes(user.shareName)"
								:user="user.shareName"
								@click="clickUser(user)" />
						</div>

						<NcButton
							:wide="true"
							variant="primary"
							:disabled="selected.length === 0"
							@click="share()">
							<template v-if="selected.length === 0">
								{{ t("news", "Share") }}
							</template>
							<template v-else-if="selected.length === 1">
								{{ t("news", "Share with") + ' ' + selected[0].displayName }}
							</template>
							<template v-else-if="selected.length > 1">
								{{ t("news", "Share with {num} users", { num: selected.length }) }}
							</template>
						</NcButton>
					</fieldset>
				</form>
			</details>
		</div>
	</NcModal>
</template>

<script lang="ts">

import { showSuccess } from '@nextcloud/dialogs'
import _ from 'lodash'
import { defineComponent } from 'vue'
import NcButton from '@nextcloud/vue/components/NcButton'
import NcLoadingIcon from '@nextcloud/vue/components/NcLoadingIcon'
import NcModal from '@nextcloud/vue/components/NcModal'
import NcUserBubble from '@nextcloud/vue/components/NcUserBubble'
import { ShareService } from '../dataservices/share.service'

type ShareUser = {
	shareName: string
	displayName: string
}

export default defineComponent({
	components: {
		NcModal,
		NcButton,
		NcUserBubble,
		NcLoadingIcon,
	},

	props: {
		/**
		 * The itemId from the item to share
		 */
		itemId: {
			type: Number,
			required: true,
		},

		itemUrl: {
			type: String,
			required: true,
		},

		itemTitle: {
			type: String,
			default: '',
		},
	},

	emits: {
		close: () => true,
	},

	data: () => {
		return {
			userName: '',
			users: [],
			selected: [],
			searching: false,
			copied: false,
		} as {
			userName: string
			users: ShareUser[]
			selected: ShareUser[]
			searching: boolean
			copied: boolean
			debounceSearchUsers?: () => void
		}
	},

	computed: {
		canUseNativeShare(): boolean {
			return typeof navigator !== 'undefined' && typeof navigator.share === 'function'
		},
	},

	created() {
		this.debounceSearchUsers = _.debounce(this.searchUsers, 800)
	},

	methods: {
		selectLink() {
			const linkInput = this.$refs.linkInput as HTMLInputElement | undefined
			linkInput?.select()
		},

		async copyLink() {
			try {
				if (navigator.clipboard?.writeText) {
					await navigator.clipboard.writeText(this.itemUrl)
				} else {
					this.selectLink()
					if (!document.execCommand('copy')) {
						return
					}
				}
				this.onLinkCopied()
			} catch {
				this.selectLink()
			}
		},

		onLinkCopied() {
			if (this.copied) {
				return
			}

			this.copied = true
			showSuccess(this.t('news', 'Article link copied to clipboard'))
			this.$emit('close')
		},

		async shareNatively() {
			if (!this.canUseNativeShare) {
				return
			}

			try {
				await navigator.share({
					title: this.itemTitle,
					url: this.itemUrl,
				})
			} catch (error) {
				if ((error as DOMException)?.name !== 'AbortError') {
					throw error
				}
			}
		},

		/**
		 * Adds or removes user to selected list
		 *
		 * @param user - User that was clicked
		 */
		clickUser(user: ShareUser) {
			const selectedUsers = this.selected.map((val: ShareUser) => {
				return val.shareName
			})
			if (selectedUsers.includes(user.shareName)) {
				this.selected.splice(selectedUsers.indexOf(user.shareName), 1)
			} else {
				this.selected.push(user)
			}
		},

		/**
		 * Searches for Users based on user input to display for sharing
		 */
		async searchUsers() {
			this.users = []
			this.searching = true
			const response = await ShareService.fetchUsers(this.userName)
			this.searching = false

			for (const user of response.data.ocs.data.users) {
				this.users.push({ displayName: user.label, shareName: user.value.shareWith })
			}
		},

		/**
		 * Shares an item with another use in the same nextcloud instance
		 */
		async share() {
			await ShareService.share(this.itemId, this.selected.map((val: ShareUser) => {
				return val.shareName
			}))

			this.$emit('close')
		},
	},
})

</script>

<style>
#share-item .user-bubble__content * {
	cursor: pointer;
}

#share-item fieldset {
	padding: 16px;
}

#share-item .article-link {
	padding: 16px 16px 8px;
}

#share-item .article-link label {
	display: block;
	margin-bottom: 6px;
	font-weight: bold;
}

#share-item .article-link-row {
	display: flex;
	gap: 8px;
	align-items: center;
}

#share-item .article-link-row input {
	flex: 1;
	width: auto;
	min-width: 0;
}

#share-item .native-share {
	margin: 8px 16px;
}

#share-item .user-share {
	margin: 8px 16px 16px;
}

#share-item .user-share summary {
	cursor: pointer;
	font-weight: bold;
	margin-bottom: 8px;
}

#share-item input {
	width: 90%;
}

#share-item .user-bubble-container {
	margin: 10px;
}

#share-item .user-bubble__wrapper {
	margin: 5px 10px;
}

</style>
