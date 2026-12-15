# teyvatgo
A fictional travel agency website that offers tours across all 7 nations of Teyvat.

## Accounts and role-based login

For a fresh database, import `teyvat-go.sql`. To add customer accounts to an existing
database, run `customer-auth-migration.sql` once. The migration preserves existing
bookings; those bookings remain unassigned to a customer.

The shared login accepts customer and Director accounts and routes each role to its
appropriate area. Director accounts open the protected `director-dashboard.php`
landing page. Staff accounts are not currently enabled for sign-in.
