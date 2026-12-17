# Backend structure

Instructor controllers, requests, and services are separated by feature under backend/app/Http/Controllers/Api/Instructor/, backend/app/Http/Requests/Instructor/, and backend/app/Services/Instructor/. Existing Eloquent models remain in backend/app/Models.

Reserved route files live under backend/routes/instructor/ and are intentionally not registered. Active Instructor API routing remains in backend/routes/saleh.php.
