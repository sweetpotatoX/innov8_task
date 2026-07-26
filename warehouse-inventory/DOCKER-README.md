# Docker Setup Guide

Everything is ready! To spin up the entire application stack (Web Server, PHP App, MySQL, Redis, and Queue Worker) in Docker, follow these steps:

1. Copy the `.env.example` to `.env` if you haven't already:
   ```bash
   cp .env.example .env
   ```

2. Start the Docker containers:
   ```bash
   docker-compose up -d --build
   ```

3. Install Composer dependencies inside the container (if vendor folder doesn't exist):
   ```bash
   docker-compose exec app composer install
   ```

4. Run the database migrations and seed the mock inventory:
   ```bash
   docker-compose exec app php artisan migrate:fresh --seed
   ```

5. Access your application!
   Open your browser and navigate to: http://localhost:8000

---

### Useful Commands

- **View Logs for the Queue Worker:**
  ```bash
  docker-compose logs -f worker
  ```

- **Stop the containers:**
  ```bash
  docker-compose down
  ```
