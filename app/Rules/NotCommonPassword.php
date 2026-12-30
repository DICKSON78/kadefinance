<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Refuses the passwords that are tried first: well-known words with a number behind them, and the user's own name or email. */
class NotCommonPassword implements DataAwareRule, ValidationRule
{
    private const WORDS = ['password', 'passw0rd', 'pass', 'secret', 'admin', 'administrator', 'welcome', 'karibu', 'qwerty', 'qwertyuiop', 'asdfghjkl', 'letmein', 'login', 'changeme', 'default', 'master', 'user', 'test', 'testing', 'abc', 'abcd', 'abcdef', 'iloveyou', 'nakupenda', 'football', 'simba', 'yanga', 'simbasc', 'tanzania', 'daressalaam', 'dodoma', 'arusha', 'mwanza', 'zanzibar', 'fedha', 'fedhadesk', 'pesa', 'mpesa', 'saccos', 'vicoba', 'mikopo', 'microfinance', 'jesus', 'yesu', 'mungu', 'january', 'february', 'march', 'april', 'june', 'july', 'august', 'september', 'october', 'november', 'december'];

    /** @var array<string, mixed> */
    private array $data = [];

    /** @param  array<string, mixed>  $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $password = Str::lower((string) $value);
        $word = (string) preg_replace('/[^a-z]/', '', strtr((string) preg_replace('/[^a-z@$]+$/', '', $password), ['0' => 'o', '@' => 'a', '$' => 's']));
        $letters = (string) preg_replace('/[^a-z]/', '', $password);

        if (array_intersect([$word, $letters], self::WORDS) !== [] || count(array_unique(str_split($password))) < 5) {
            $fail('This password is one of the first that would be guessed. Choose another.');

            return;
        }

        $changesOwn = $attribute === 'new_password';
        $names = [$this->data['name'] ?? ($changesOwn ? Auth::user()?->name : null), $this->data['email'] ?? ($changesOwn ? Auth::user()?->email : null)];
        foreach (array_filter($names, is_string(...)) as $name) {
            foreach (preg_split('/[^a-z]+/', Str::lower(Str::before($name, '@'))) ?: [] as $part) {
                if (strlen($part) >= 4 && $part === $letters) {
                    $fail('A password must not be your own name or email.');

                    return;
                }
            }
        }
    }
}
