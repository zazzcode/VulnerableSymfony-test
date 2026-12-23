# Symfony Blog

> [!CAUTION]
> Do not deploy this application in a public environment.

This project is a Symfony blog application.

![Screensho](resources/screenshot.png)

## Deployment

### Public Docker image

The easiest way to deploy the application is to use the public Docker image.

```bash
docker run -d --name VulnerableSymfony -p 8000:80 secureaks/vulnerablesymfony:latest
```

The application will be available at [http://localhost:8000](http://localhost:8000).

### Build the Docker image manually

You can build the Docker image manually, for example to customize the application.

First, clone the repository:

```bash
git clone https://github.com/Secureaks/VulnerableSymfony.git
cd VulnerableSymfony
```

Then build and run the Docker image:

```bash
docker buildx build --platform linux/amd64 -t secureaks/vulnerablesymfony:latest . --progress=plain
docker run -d --name vulnerablesymfony -p 8000:80 secureaks/vulnerablesymfony:latest
```

The application will be available at [http://localhost:8000](http://localhost:8000).

### Manual installation on Linux

If you prefer to install the application manually (without building a Docker image), you can follow the instructions below.

This guide is based on Ubuntu 26.04 with PHP 8.5, the oldest PHP version that the application accepts. For other distributions, you will need to adapt the commands.

#### Install the dependencies

```bash
apt install php-xml php-intl php-curl php-mbstring php-mysql php-sqlite3 php-zip php-gd php-imagick
```

#### Clone the repository

```bash
git clone https://github.com/Secureaks/VulnerableSymfony.git
cd VulnerableSymfony
```

#### Set the environment variables

```bash
cp .env .env.local
nano .env.local
```

#### Run the following commands

**Existing database:** `doctrine:schema:update --force` deletes every table in the database that does not belong to this
application. Back the database up and run `php bin/console doctrine:schema:update --dump-sql` first. It only shows the
changes. Stop if it lists a `DROP TABLE` for a table you need.

```bash
composer install
php bin/console doctrine:database:create # May be optional if the database already exists
php bin/console doctrine:schema:update --force
php bin/console blog:init 15
```

#### Start the dev server

```bash
symfony serve
```

Or:

```bash
php -S 0.0.0.0:8000 -t public
```

### Run the tests

The tests need a MySQL database of their own. Set `DATABASE_URL` in `.env.test.local`; the name of the database gets the
suffix `_test`. Every test drops and creates all tables in that database again.

```bash
APP_ENV=test php bin/console doctrine:database:create --if-not-exists
php bin/phpunit
```

### Emails

If you want to try the password reset feature, you will need to configure the email sending. You need to uncomment 
the `MAILER_DSN` and `MAILER_SENDER` environment variables in the `.env.local` file, and set them up with your own values,
such as below:

```yaml
MAILER_DSN=smtps://user%40example.com:"password"@smtp.example.com:465
MAILER_SENDER=user@example.com
```

Then, you need to run the following command for the email to be sent:

```bash
php bin/console messenger:consume async
```

> [!WARNING]  
> This feature is not set up in the docker image, so if you want to test it, you will need to run the project manually.

### Cron job

The cron job is set up in the Docker image. If you want to enable it in your local
environment, you will need to set up the cron job manually. You can do this by adding the following line to your 
`/etc/crontab` file:

```bash
*  *    * * *   root    cd /app && bash bin/script
```

Then make sure the `bin/console` file is owned by `www-data` (but the script itself should not be owned by `root`):

```bash
chown www-data:www-data bin/console
```

## Credits

This project is provided by [Secureaks](https://secureaks.com).

## Contributing

If you want to contribute to this project, feel free to open an issue or a pull request with your changes.

## License

This project is licensed under the ATTRIBUTION-NONCOMMERCIAL-SHAREALIKE 4.0 INTERNATIONAL (CC BY-NC-SA 4.0) license. 

You are free to:

- Share — copy and redistribute the material in any medium or format
- Adapt — remix, transform, and build upon the material

The licensor cannot revoke these freedoms as long as you follow the license terms.

Under the following terms:

- Attribution — You must give appropriate credit , provide a link to the license, and indicate if changes were made . You may do so in any reasonable manner, but not in any way that suggests the licensor endorses you or your use.
- NonCommercial — You may not use the material for commercial purposes .
- ShareAlike — If you remix, transform, or build upon the material, you must distribute your contributions under the same license as the original.

No additional restrictions — You may not apply legal terms or technological measures that legally restrict others from doing anything the license permits.

See the [LICENSE](LICENSE) file for details.

