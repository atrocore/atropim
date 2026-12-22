<?php
/**
 * AtroCore Software
 *
 * This source file is available under GNU General Public License version 3 (GPLv3).
 * Full copyright and license information is available in LICENSE.txt, located in the root directory.
 *
 * @copyright  Copyright (c) AtroCore GmbH (https://www.atrocore.com)
 * @license    GPLv3 (https://www.gnu.org/licenses/)
 */

declare(strict_types=1);

namespace Pim\Repositories;

use Atro\Core\Templates\Repositories\Hierarchy;
use Atro\Core\EventManager\Event;
use Atro\Core\Utils\Util;
use Atro\ORM\DB\RDB\Mapper;
use Doctrine\DBAL\ParameterType;
use Atro\Core\Exceptions\BadRequest;
use Espo\ORM\Entity;

class Product extends Hierarchy
{
    public function getProductsIdsViaAccountId(string $accountId): array
    {
        $idColumn = $this->getTableName() . '_id';
        $res = $this->getConnection()->createQueryBuilder()
            ->select('p.id')
            ->distinct()
            ->from($this->getConnection()->quoteIdentifier($this->getTableName() . '_channel'), 'pc')
            ->innerJoin('pc', $this->getConnection()->quoteIdentifier($this->getTableName()), 'p', "pc.$idColumn=p.id AND p.deleted=:false")
            ->innerJoin('pc', $this->getConnection()->quoteIdentifier('channel'), 'c', 'pc.channel_id=c.id AND c.deleted=:false')
            ->innerJoin('pc', $this->getConnection()->quoteIdentifier('account'), 'a', 'a.channel_id=c.id AND a.deleted=:false')
            ->where('pc.deleted=:false')
            ->andWhere('a.id=:id')
            ->setParameter('id', $accountId)
            ->setParameter('false', false, Mapper::getParameterType(false))
            ->fetchAllAssociative();

        return array_column($res, 'id');
    }

    public function getCategoriesChannelsIds(string $productId): array
    {
        $idColumn = $this->getTableName() . '_id';
        $res = $this->getConnection()->createQueryBuilder()
            ->select('cc.channel_id')
            ->from($this->getConnection()->quoteIdentifier('category_channel'), 'cc')
            ->where('cc.deleted=:false')
            ->andWhere(
                "cc.category_id IN (SELECT pc.category_id FROM {$this->getConnection()->quoteIdentifier($this->getTableName() . '_category')} pc WHERE pc.deleted=:false AND pc.$idColumn=:productId)"
            )
            ->setParameter('productId', $productId)
            ->setParameter('false', false, Mapper::getParameterType(false))
            ->fetchAllAssociative();

        return array_column($res, 'channel_id');
    }

    public function getInputLanguageList(): array
    {
        return $this->getConfig()->get('inputLanguageList', []);
    }

    public function unlinkProductsFromNonLeafCategories(): void
    {
        $parentCategoriesIds = $this->getEntityManager()->getRepository('Category')->getIdsWithChildren();
        if (empty($parentCategoriesIds)) {
            return;
        }

        $idColumn = $this->getTableName() . '_id';
        $data = $this->getConnection()->createQueryBuilder()
            ->select("$idColumn, category_id")
            ->from($this->getTableName() . '_category')
            ->where('category_id IN (:parentCategoriesIds)')
            ->andWhere('deleted = :false')
            ->setParameter('parentCategoriesIds', $parentCategoriesIds, Mapper::getParameterType($parentCategoriesIds))
            ->setParameter('false', false, Mapper::getParameterType(false))
            ->fetchAllAssociative();

        foreach ($data as $row) {
            $product = $this->get($row[$idColumn]);
            $category = $this->getEntityManager()->getRepository('Category')->get($row['category_id']);
            if (!empty($product) && !empty($category)) {
                $this->unrelate($product, 'categories', $category);
            }
        }
    }

    /**
     * @inheritDoc
     */
    public function findRelated(Entity $entity, $relationName, array $params = [])
    {
        // prepare params
        $params = $this
            ->dispatch('ProductRepository', 'findRelated', new Event(['entity' => $entity, 'relationName' => $relationName, 'params' => $params]))
            ->getArgument('params');

        if ($relationName == 'categories' && !empty($params)) {
            if (isset($params['additionalColumns']['sorting'])) {
                unset($params['additionalColumns']['sorting']);
            }
        }

        return parent::findRelated($entity, $relationName, $params);
    }

    /**
     * Is product can linked with non-lead category
     *
     * @param Entity|string $category
     *
     * @return bool
     * @throws BadRequest
     */
    public function isProductCanLinkToNonLeafCategory(string $categoryId): bool
    {
        if ($this->getConfig()->get('productCanLinkedWithNonLeafCategories', false)) {
            return true;
        }

        if ($this->getEntityManager()->getRepository('Category')->hasChildren($categoryId)) {
            throw new BadRequest($this->translate("productCanNotLinkToNonLeafCategory", 'exceptions', 'Product'));
        }

        return true;
    }

    public function getTableName(): string
    {
        return Util::toUnderScore(lcfirst($this->entityName));
    }

    protected function afterSave(Entity $entity, array $options = [])
    {
        parent::afterSave($entity, $options);

        if (
            !$this->isMultiParents()
            && !empty($entity->get('mainChild'))
            && ($entity->isAttributeChanged('mainChild') || $entity->isAttributeChanged('parentId'))
        ) {
            $siblings = $this->where([
                'parentId'  => $entity->get('parentId'),
                'mainChild' => true,
                'id!='      => $entity->get('id')
            ])->find();

            foreach ($siblings as $sibling) {
                $sibling->set('mainChild', false);
                $this->save($sibling);
            }
        }
    }

    protected function afterRestore($entity)
    {
        parent::afterRestore($entity);

        $this->getConnection()
            ->createQueryBuilder()
            ->update('associated_' . $this->getTableName())
            ->set('deleted', ':false')
            ->where('associating_item_id = :productId')
            ->orWhere('associated_item_id = :productId')
            ->andWhere('deleted = :true')
            ->setParameter('false', false, ParameterType::BOOLEAN)
            ->setParameter('productId', $entity->get('id'), Mapper::getParameterType($entity->get('id')))
            ->setParameter('true', true, ParameterType::BOOLEAN)
            ->executeStatement();
    }

    protected function translate(string $key, string $label, $scope = ''): string
    {
        return $this->container->get('language')->translate($key, $label, $scope);
    }

    protected function dispatch(string $target, string $action, Event $event): Event
    {
        return $this->container->get('eventManager')->dispatch($target, $action, $event);
    }
}
