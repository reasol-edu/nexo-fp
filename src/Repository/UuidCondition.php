<?php

declare(strict_types=1);

namespace App\Repository;

use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Uid\Uuid;

/**
 * Condición «el campo es uno de estos ids» para consultas DQL.
 *
 * Se compara id a id con el tipo «uuid» explícito porque `IN (:ids)` convierte los identificadores a texto y
 * no encuentra nada en los motores que los guardan en binario (MySQL, SQLite).
 */
final class UuidCondition
{
    /**
     * Añade la condición a la consulta. Los textos que no son un UUID se ignoran.
     *
     * @param iterable<Uuid|string> $ids
     *
     * @return bool false si no quedó ningún id válido: la consulta no se ha tocado y no hay nada que buscar
     */
    public static function whereAnyOf(QueryBuilder $qb, string $field, iterable $ids): bool
    {
        $prefix     = 'any_' . preg_replace('/\W+/', '_', $field) . '_';
        $conditions = [];
        foreach ($ids as $id) {
            if (\is_string($id) && !Uuid::isValid($id)) {
                continue;
            }
            $parameter    = $prefix . \count($conditions);
            $conditions[] = $field . ' = :' . $parameter;
            $qb->setParameter($parameter, $id, 'uuid');
        }

        if ($conditions === []) {
            return false;
        }

        $qb->andWhere('(' . implode(' OR ', $conditions) . ')');

        return true;
    }
}
