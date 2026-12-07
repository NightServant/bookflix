<?php

namespace Database\Factories;

use App\Models\ContentSource;
use App\Models\ReaderAnnotation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReaderAnnotation>
 */
class ReaderAnnotationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'content_source_id' => ContentSource::factory()->verified(),
            'media_id' => fn (array $attributes) => ContentSource::query()->whereKey($attributes['content_source_id'])->sole()->media_id,
            'kind' => 'highlight',
            'cfi' => 'epubcfi(/6/4!/4/2/1:0,/1:'.fake()->numberBetween(10, 90).')',
            'excerpt' => fake()->sentence(),
            'note' => null,
            'chapter' => 'Chapter 1',
            'percent' => fake()->randomFloat(2, 0, 99),
        ];
    }

    public function bookmark(): static
    {
        return $this->state(fn () => ['kind' => 'bookmark', 'cfi' => 'epubcfi(/6/8!/4/2/1:0)']);
    }
}
