
# SideQuest Campus

SideQuest Campus is a micro-events and hobby meetup portal
for university students.

## Course

BIC21203 Web Development Group Project
Universiti Tun Hussein Onn Malaysia (UTHM)

## Technologies Used

- HTML
- CSS
- JavaScript
- PHP
- MySQL / MariaDB
- PDO
- XAMPP
- GitHub

## Database Tables

- users
- categories
- events
- rsvps

## Project Setup

1. Install XAMPP and Git.
2. Start Apache and MySQL in XAMPP Control Panel.
3. Clone this repository into C:\xampp\htdocs.
4. Open http://localhost/phpmyadmin/.
5. Create a database named sidequest_campus.
6. Select the database and click Import.
7. Import database/schema.sql into the empty database.
8. Copy config.example.php and rename the copy
   to config.local.php.
9. Update the database credentials if necessary.
10. Open the project folder in Visual Studio Code.

## Test Database Connection

Open the following URL in your browser:

http://localhost/sidequest-campus/test_connection.php

The page should display a successful database connection
message and four event categories.

## Security

Do not upload config.local.php or personal database
credentials to GitHub.

The default XAMPP credentials are for local development only.

## Project Status

- Repository Setup: Completed
- Database Schema: Created
- PHP PDO Connection: Completed
- Local Connection Testing: Completed
- Schema Import Testing: Pending
- Authentication: Pending
- Event CRUD: Pending
- RSVP System: Pending
- Frontend Integration: Completed
