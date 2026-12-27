# Demo script (about 6 minutes)

**Before you start:** import `database/fixmate_db.sql` again to reset the data. Open two browsers (or one normal and one
private window): Rahim (customer) in the first, Jahid (technician) in the second. Password: `fixmate123`.

| Step | Who | Do this | Say this |
|---|---|---|---|
| 1 | Rahim 01711000001 | Find a technician > Plumber > Pipe leakage repair (F2) | Faruk also does this service, but he has no certificate, so the query hides him. |
| 2 | Rahim | Choose a time with Jahid, describe the problem, confirm (F3) | A trigger refuses a slot that is already booked on that date. |
| 3 | Jahid 01812000001 | Open the bell (F12), then My jobs > Accept (F7) | The same trigger that saves the status also writes the timeline, the audit log and the notification. |
| 4 | Jahid | Click through to Completed | Steps cannot be skipped: the database checks the order. |
| 5 | Rahim | My bookings > Pay, choose JAHID30 and bKash (F9, F10) | The trigger works out the amount and marks the offer as used. |
| 6 | Rahim | Write a review (F4) | A trigger recalculates the technician's average rating. |
| 7 | Jahid | Earnings (F13). Pick the year of the booking | Monthly totals with GROUP BY and a LEFT JOIN on payments. |
| 8 | Rahim | Report a problem with a booking (F11) | |
| 9 | Admin 01700000001 | Disputes > Start review > add notes > Resolve (F11) | It moves only forward, and notes are required. |
| 10 | Admin | Monitor > Audit log (F8) | Everything we just did is here: who, what and when. |

If there is time: register a customer (F1), register a technician and upload a certificate (F5), add an overlapping slot (F6).
