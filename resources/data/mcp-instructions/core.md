Pages live in spaces (use list-spaces-tool to find a space slug) and hold Markdown; [[Title]] links to another page. Every body change is kept as a revision. Spaces and pages are shared with every member of the workspace unless marked private; a private space hides all its pages.

The Kanban board is the task list: columns are todo, in_progress and done. Only the 10 most recent done tasks stay on the board, older ones are archived. Use update-task-tool with status (and optionally position) to move a card.

Reminders have a due time and optionally repeat. Completing a recurring one rolls it forward to its next occurrence; completing a one-off keeps it in the completed list. They can be linked to a page or a task.

Uploads holds finished files, such as presentations made in a session, each with one category and any tags. To add one, call add-upload-tool and send the file to the link it returns; reuse an existing category where one fits.

Calendar feeds are ICS addresses (Meetup groups, Luma calendars, ...) shown in the dashboard agenda. Call list-calendar-feeds-tool before add-calendar-feed-tool to avoid duplicates, and check the answer's loaded flag.

Deleting is permanent. Look a record up first and confirm with the user before deleting.
