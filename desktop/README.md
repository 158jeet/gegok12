# TagoreK12 Windows Client

Offline-first staff client scaffold.
## Offline attendance conflict handling

The Windows client caches the teacher's assigned classes, students and current-day attendance, then stores offline attendance changes in an IndexedDB outbox. Each change carries the server version timestamp captured at bootstrap (or the row's own updated_at). On reconnect, the client submits the outbox using stable change IDs.

If the server record changed after the cached version, the API returns a conflict and the client keeps that change in the outbox. The conflict panel displays the server snapshot beside the offline payload and requires an explicit choice:

- **Keep server version**: discard the pending local change and retain the latest server record.
- **Apply offline version**: apply the offline change only if the server row still matches the snapshot used when the conflict was created. If it changed again, the API returns HTTP 409 and the client refreshes the conflict for a new decision.

Resolved changes are removed from the outbox only after the server confirms resolution. Network failures leave pending changes intact. This client remains limited to staff attendance; it is not a general offline ERP client.
