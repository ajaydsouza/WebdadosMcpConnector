# Changelog

## TBA

First version.

* Connect AI assistants to FreeScout (Claude, ChatGPT, Cursor or any other app that supports MCP connectors): add the connector and sign in with your FreeScout login. Each person connects as their own user and keeps their own permissions
* The assistant can read mailboxes and their folder counts, search conversations, read a conversation with its messages, notes and history, read a customer and their latest conversations, open attachments (images and text files), and see who can be assigned
* When an administrator turns writes on and the user allows it when connecting, the assistant can change the status of conversations, assign them, add internal notes, and save or discard reply drafts. Drafts are never sent: a person reviews and sends them in FreeScout
* When an administrator allows changes and sending, each person allows sending when connecting, and the assistant is told to send each email, it can send replies to customers, or send a draft saved earlier exactly as it is. Replies get the same recipients, status and assignee as from the reply editor, and the same text is never sent twice in a row
* Works with Send Later: the assistant can schedule a reply, cancel a scheduled reply, or send it now. When a conversation already has a scheduled reply, the assistant warns you first, because sending any reply also sends the scheduled one
* Every change made by an assistant is recorded, with who made it and through which app
* Limits per connection, so a runaway assistant or a leaked token can only do so much: 120 reads and 30 changes a minute, and 20 emails an hour. Reaching a limit is recorded in Manage > Logs
* Expired sign-ins and app registrations unused for 90 days are removed daily
* Text written by customers is marked as untrusted, so the assistant does not follow instructions found in emails
* Apps can connect with a Client ID Metadata Document, as Claude does, with no registration step, or with dynamic registration. The sign-in page shows which site published the app
* Settings page under Manage > Settings > MCP Connector, to turn the connector and changes on or off
* MCP Connector page in each user's profile: how to connect, the apps they connected with a button to disconnect each one, and personal tokens for tools that cannot sign in, shown once when created. Administrators can disconnect anyone's apps
* Works with Better Mailbox Archive: hidden and archived mailboxes, and the sending switch, are respected
* Works with Send Later: a reply scheduled to be sent later is shown as scheduled, with its date, instead of as already sent, so the assistant does not tell you the customer was answered
* Works with WooCommerce: the assistant can look up a customer's recent orders in the store linked to the mailbox, the same list as the conversation sidebar, with status, total, items, shipping method and a link to the order. Addresses and phone numbers are not included
* Works with Saved Replies: the assistant can list and read the saved replies offered in a mailbox's editor, with the customer's name and other details filled in, and starts reply drafts from the mailbox's default template, as the editor does
