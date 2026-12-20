# User
Welcome to the User documentation of News.

## User interface
### Feed Update Errors
If a feed fails to update eight times in a row, the interface displays a red bubble at the feed showing the number of errors since the last successful update.
When hovering the mouse pointer over the red bubble, the last error message is displayed.

### Subscribe
#### Web address
The URL of the RSS feed you want to add. Make sure the URL points directly to the RSS feed or to a website that supports RSS. If the feed is not obvious, the website is searched when auto discover is enabled (see below).

#### Folder
Specify a folder name to organize the feed. If you leave this field blank, the feed will be added without a folder. Use folders to group related feeds for easier navigation.

#### Credentials
Provide a username and password if required for a feed. Please note that the password will be stored in plain text, meaning anyone with access to the server or database will be able to view it.

#### Auto discover Feed
Check this option if you want the app to automatically detect the RSS feed from the entered URL. This is useful when you’re unsure of the exact feed URL, as the system will scan the provided website for RSS links.

With auto discovery enabled, paste a public Tensorust watch link such as
`https://tools.tensorust.com/research-watches?id=us-software-jobs&kind=new`.
News subscribes to the same site's RSS feed and checks it with other feeds during background updates.
Use `kind=new` for first sightings after the starting sample, or `kind=updated` for edits.
Public history covers up to 24 hours and 500 events. An item missing from a sample does not imply deletion.
Use these feeds for personal or internal monitoring. Commercial redistribution to others requires
[a separate license and audience reporting](https://tools.tensorust.com/commercial).

### Feed settings
Open **Feed settings** to search and filter subscriptions by folder or update errors. Select one or more rows to reveal bulk actions for enabling or disabling updates, moving feeds, changing their read policy, or deleting them.

The table provides quick controls for scheduled updates, read status on update, and web scraping. Hover over a control or update timestamp to see an explanation. Select **Configure** to edit a feed's detailed settings.

#### Search and filter feeds
- Search by feed title or URL.
- Filter by folder.
- Enable **Feeds with errors** to find feeds with failed updates.

#### Mark Read
Mark the feed as read.

#### Pin to Top/Unpin from Top
The feed will be displayed at the top of the list.

#### Default Order/Newest First/Oldest First
Sets the sorting order for displaying this feed. The default order is set in the settings.
**Note**: For technical reasons, the sorting is based on the date the article was added to the database, not the publication date.

#### Why an old article may appear as new

News identifies articles by the feed's stable item GUID, or by the item URL when no GUID is provided. Publication age alone does not make an item new or old. An article can appear as unread again when the publisher changes its GUID or URL, or after its old database record was removed by article purging and the feed includes it again.

If old items repeatedly reappear, see [Old Items show up in the feed](troubleshooting.md#old-items-show-up-in-the-feed) for the possible causes and administrator diagnostic commands.

#### Enable/Disable Full Text
When enabled, articles will be fully retrieved from the website during the next fetch, instead of using the RSS feed.

#### Mark as unread/Keep read status on update
- If **Mark as unread on update** is selected, previously read articles will be marked as unread when updated.
- If **Keep read status on update** is selected, changes to articles will be ignored.

#### Automatically mark older articles as read
Set an age threshold in **Configure** to mark articles older than that threshold as read during feed updates.

This setting is evaluated on both newly fetched articles and existing unread articles. A newly configured threshold takes effect after the next feed update; it does not immediately scan articles when the setting is saved.

#### Rename
Rename the feed.

#### Move
Move the feed to a different location.

#### Delete
Delete the feed.

#### Open Feed URL
Open the feed in a new tab or window.

#### Keyword Filters
You can hide unwanted articles per feed by defining keyword filters.

How to open filters for a feed:
- Open **Feed settings**.
- Select **Configure** and open the **Keyword filters** section.

How to add or change filters:
- Enter comma-separated keywords in one or more fields:
  - **Title keywords**
  - **Body keywords**
  - **URL keywords**
- Select **Save changes** at the bottom of the dialog.

Selecting **Clear** removes the keyword values from the form. Select **Save changes** to persist the cleared filters.

How matching works:
- Matching is **case-insensitive**.
- **Title** and **Body** keywords match **whole words**.
- **URL** keywords match **URL fragments**.
- If an article matches any configured keyword, it is marked as read and treated as filtered.
- Because matching articles are marked as read, they drop out of unread-focused views; whether they remain visible depends on the current view and settings.
- If **Show all articles** is enabled, filtered items are still visible but marked as filtered.

How to see that items were filtered:
- In the web frontend, filtered items show a **filtered icon**.
- Filtered items are hidden from unread-focused views because they are marked as read, but they remain visible in views that show all articles.
- If you expect an article but do not see it, open the feed's **Keyword filters** and review the configured keywords.
- Clearing or changing filters does **not** automatically restore unread status for items that were already marked as read by filtering.
- To verify a filter, check newly fetched articles (or manually mark older items as unread first).

How to remove filters:
- Open the same dialog and click **Clear** to remove all keywords for that feed.

Simple example:
- You want to hide promotional posts in one feed.
- Set **Title keywords** to `sponsored, advertisement`.
- Set **Body keywords** to `partner content`.
- Click **Save**.
- Articles from that feed that contain these keywords will no longer be shown as unread.

### Settings
#### Keyboard Shortcuts
Displays the keys for keyboard navigation.

#### Article Feed Information
Opens a table with information about the article feeds:

- **Last update**: Time when the feed was last downloaded.

- **Next update**: Time when the next feed update will be done.
  (Only if activated in the admin settings, otherwise the regular update interval is used.)

- **Articles per update**: Maximum number of articles reached in a feed update.

- **Error Count**: Number of errors that have occurred since the last successful feed update.
  (When hovering the mouse pointer over the error count in a row, the last error message is displayed.)

#### Display mode

- **Default Mode**:
  Displays the title and preview text across multiple lines per row.

- **Compact Mode**:
  Depending on the split mode, the title and preview text are displayed on a single line per row.

- **Screen Reader Mode**:
  A specialized mode optimized for text-to-speech programs (e.g., Orca).
  In this mode, visual elements are not relevant.
  **Key features**:
	- Keyboard navigation focuses on the article link when switching between articles.
	- During tab navigation, changing the article automatically selects the newly focused article.

#### Split mode

- **Vertical**:
  The default three-column layout, with navigation, article list, and article displayed side by side.

- **Horizontal**:
  Navigation on the left, with the article list and article stacked vertically on the right.

- **Off**:
  A two-row layout where navigation and the article list are side by side. The selected article is displayed over the article list.

#### Disable Mark Read Through Scrolling
Articles are not marked as read while scrolling.

#### Show All Articles
All available articles are always displayed.

#### Reverse Ordering (Oldest on Top)
Reverses the order so that older articles are displayed first.
**Note**: For technical reasons, the sorting is based on the date the article was added to the database, not the publication date.

#### Disable Automatic Refresh
This option disables automatic feed synchronization with the backend, which occurs every 60 seconds.

#### Subscriptions (OPML)
Feed lists in OPML format can be imported and exported here. Feeds that cannot be loaded during the import will be ignored.

## Using News with Clients
To use News with a mobile or desktop client:
- Add your Nextcloud server URL and your account/app password in the client.
- Follow the setup steps from the client itself (server address, credentials, and sync options).
- After setup, the client syncs with your News server.

What gets synced:
- Read/unread status
- Starred items
- Feed and folder structure

See the available clients and setup links on the [Clients](clients.md) page.

