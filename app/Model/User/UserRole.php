<?php declare(strict_types=1);

namespace App\Model\User;


enum UserRole: string
{
	case User = 'user';
	case Admin = 'admin';


	/** @return array<string, string> */
	public static function labels(): array
	{
		return [
			self::User->value => 'Uživatel',
			self::Admin->value => 'Správce',
		];
	}
}
