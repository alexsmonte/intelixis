<?php
declare(strict_types=1);

namespace App\Validation;

final class Cpf
{
    /** Aceita CPF sem máscara ou com a máscara convencional. Não corrige entrada inválida. */
    public static function normalizar(mixed $valor): mixed
    {
        if (!is_string($valor)) {
            return $valor;
        }
        $valor = trim($valor);
        if ($valor === '') {
            return null;
        }
        if (preg_match('/\A[0-9]{3}\.[0-9]{3}\.[0-9]{3}-[0-9]{2}\z/', $valor) === 1) {
            return str_replace(['.', '-'], '', $valor);
        }
        return $valor;
    }

    /** Valida os onze dígitos de um CPF normalizado, sem consultar dados externos. */
    public static function valido(mixed $valor): bool
    {
        if (!is_string($valor) || preg_match('/\A[0-9]{11}\z/', $valor) !== 1
            || preg_match('/\A([0-9])\1{10}\z/', $valor) === 1) {
            return false;
        }
        for ($pos = 9; $pos <= 10; $pos++) {
            $soma = 0;
            for ($i = 0; $i < $pos; $i++) {
                $soma += (int)$valor[$i] * ($pos + 1 - $i);
            }
            $resto = $soma % 11;
            $digito = $resto < 2 ? 0 : 11 - $resto;
            if ((int)$valor[$pos] !== $digito) {
                return false;
            }
        }
        return true;
    }
}
