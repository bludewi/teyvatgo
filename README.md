# teyvatgo
A fictional travel agency website that offers tours across all 7 nations of Teyvat.

## Customer accounts

For a fresh database, import `teyvat-go.sql`. To add customer accounts to an existing
database, run `customer-auth-migration.sql` once. The migration preserves existing
bookings; those bookings remain unassigned to a customer.

## Booking reservations

The booking journey uses shared package inventory and stores passenger and add-on
records with each reservation. For an existing database, run
`booking-workflow-migration.sql` once after `customer-auth-migration.sql`.
Fresh databases get the same tables from `teyvat-go.sql`.

New reservations are pending and hold their package slots for 24 hours. Expired
pending reservations are marked expired and their slots are released on the next
booking, catalog, confirmation, or My Bookings request; no scheduled task is
configured. Customers can cancel pending reservations from My Bookings, which
also releases the held slots.
