Create a Google Auth Platform client.
https://console.cloud.google.com/auth/clients

Enable the Google Calendar API
https://console.cloud.google.com/apis/library/calendar-json.googleapis.com

For Google Meet, enable the Google Meet REST API
https://console.cloud.google.com/apis/library/meet.googleapis.com

Add the scopes the sources ask for under Data access. The Meet scope is sensitive, so Google has to verify the client before users outside the own organisation can grant it.
https://console.cloud.google.com/auth/scopes

- Google Calendar: `https://www.googleapis.com/auth/calendar.events.readonly`
- Google Meet: `openid` and `https://www.googleapis.com/auth/meetings.space.readonly`

Both sources use the same client and the same redirect URI.
