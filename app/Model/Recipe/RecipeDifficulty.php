<?php declare(strict_types=1);

namespace App\Model\Recipe;


enum RecipeDifficulty: string
{
	case Easy = 'easy';
	case Medium = 'medium';
	case Hard = 'hard';


	public static function cardLabel(?string $value): ?string
	{
		return self::labels()[$value ?? ''] ?? null;
	}


	/** @return array<string, string> */
	public static function labels(): array
	{
		return [
			self::Easy->value => 'Snadná',
			self::Medium->value => 'Střední',
			self::Hard->value => 'Náročná',
		];
	}
}
