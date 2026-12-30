<?php

namespace Database\Seeders;

use App\Enums\SeatType;
use App\Enums\ShowtimeFormat;
use App\Models\Booking;
use App\Models\BookingItem;
use App\Models\Cinema;
use App\Models\Genre;
use App\Models\Hall;
use App\Models\Movie;
use App\Models\Payment;
use App\Models\SeatReservation;
use App\Models\Setting;
use App\Models\Showtime;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use LogicException;

class DemoSeeder extends Seeder
{
    /**
     * Fill an empty development database with sample data. The accounts use a known password.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new LogicException('Demo data must not be seeded in production.');
        }

        if (Cinema::query()->exists()) {
            $this->command->warn('Demo data skipped: the database already has a cinema.');

            return;
        }

        User::factory()->admin()->create(['name' => 'Demo Admin', 'email' => 'admin@example.com']);
        $customer = User::factory()->create(['name' => 'Test User', 'email' => 'test@example.com']);

        $this->seedSettings();

        $cinema = Cinema::factory()->create(['name' => 'Demo Cinema', 'slug' => 'demo-cinema', 'city' => 'Kathmandu']);
        $halls = Hall::factory()
            ->count(2)
            ->for($cinema)
            ->withSeats()
            ->sequence(['name' => 'Hall 1'], ['name' => 'Hall 2'])
            ->create();

        $this->seedShowtimes($halls, $this->seedMovies());
        $this->seedConfirmedBooking($customer);
    }

    private function seedSettings(): void
    {
        $settings = [
            'default_calendar' => 'bs',
            'allow_user_calendar' => true,
            'hold_minutes' => 10,
            'advance_booking_days' => 7,
            'booking_closes_minutes_before' => 15,
            'cleaning_minutes' => 20,
        ];

        foreach ($settings as $key => $value) {
            Setting::query()->create(['key' => $key, 'value' => $value]);
        }
    }

    /**
     * @return Collection<int, Movie> The movies that can be scheduled
     */
    private function seedMovies(): Collection
    {
        $genres = Genre::factory()
            ->count(4)
            ->sequence(
                ['name' => 'Action', 'name_ne' => 'एक्सन'],
                ['name' => 'Drama', 'name_ne' => 'नाटक'],
                ['name' => 'Comedy', 'name_ne' => 'हास्य'],
                ['name' => 'Family', 'name_ne' => 'पारिवारिक'],
            )
            ->create();

        $movies = Movie::factory()
            ->count(5)
            ->sequence(
                ['title' => 'Himalko Chhaya', 'title_ne' => 'हिमालको छाया', 'release_date' => today()->subDays(10)],
                ['title' => 'Kathmandu Express', 'title_ne' => 'काठमाडौं एक्सप्रेस', 'release_date' => today()->subDays(5)],
                ['title' => 'Monsoon Letters', 'title_ne' => null, 'release_date' => today()->subDays(2)],
                ['title' => 'Everest Rising', 'title_ne' => null, 'release_date' => today()->addDays(4)],
                ['title' => 'Dashain Ghar', 'title_ne' => 'दशैं घर', 'release_date' => today()->addDays(30)],
            )
            ->create();

        $comingSoon = Movie::factory()->comingSoon()->create(['title' => 'The Last Trail']);
        $draft = Movie::factory()->draft()->create(['title' => 'Untitled Draft']);

        foreach ([...$movies, $comingSoon, $draft] as $index => $movie) {
            $movie->genres()->attach([$genres[$index % 4]->id, $genres[($index + 1) % 4]->id]);
        }

        return $movies;
    }

    /**
     * Three shows a day in each hall for a week, starting tomorrow.
     *
     * @param  Collection<int, Hall>  $halls
     * @param  Collection<int, Movie>  $movies
     */
    private function seedShowtimes(Collection $halls, Collection $movies): void
    {
        $slot = 0;

        foreach (range(1, 7) as $day) {
            $date = today()->addDays($day);
            $released = $movies->filter(fn (Movie $movie) => $movie->release_date !== null && $movie->release_date->lte($date))->values();

            foreach ($halls as $hall) {
                foreach ([11, 15, 19] as $hour) {
                    $startsAt = $date->setTime($hour, 0);
                    $movie = $released[$slot++ % $released->count()];

                    $showtime = Showtime::factory()->for($movie)->for($hall)->startingAt($startsAt)->create([
                        'ends_at' => $startsAt->addMinutes($movie->duration_minutes + 20),
                        'format' => $hour === 19 ? ShowtimeFormat::ThreeD : ShowtimeFormat::TwoD,
                    ]);

                    $showtime->prices()->createMany([
                        ['seat_type' => SeatType::Standard, 'price' => 35000],
                        ['seat_type' => SeatType::Premium, 'price' => 50000],
                        ['seat_type' => SeatType::Recliner, 'price' => 80000],
                    ]);
                }
            }
        }
    }

    private function seedConfirmedBooking(User $customer): void
    {
        $showtime = Showtime::query()->orderBy('starts_at')->firstOrFail();
        $seats = $showtime->hall->seats()->where('type', SeatType::Standard)->orderBy('id')->limit(2)->get();

        $booking = Booking::factory()->confirmed()->for($customer)->for($showtime)->create([
            'customer_name' => $customer->name,
            'customer_email' => $customer->email,
            'subtotal' => 70000,
        ]);

        foreach ($seats as $seat) {
            BookingItem::factory()->for($booking)->for($seat)->create(['seat_label' => $seat->row_label.$seat->number]);
            SeatReservation::factory()->confirmed()->for($booking)->for($seat)->create();
        }

        Payment::factory()->paid()->for($booking)->create(['amount' => 70000]);
    }
}
