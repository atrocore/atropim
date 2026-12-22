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

namespace Pim\SelectManagers;

use Atro\ORM\DB\RDB\Mapper;
use Doctrine\DBAL\Query\QueryBuilder;
use Atro\Core\Exceptions\BadRequest;
use Espo\ORM\IEntity;
use Pim\Core\SelectManagers\AbstractSelectManager;

class Category extends AbstractSelectManager
{
    public function addChildrenCount(QueryBuilder $qb, IEntity $relEntity, array $params, Mapper $mapper)
    {
        if (!empty($params['aggregation'])) {
            return;
        }

        $queryConverter = $mapper->getQueryConverter();

        $tableAlias = $queryConverter->getMainTableAlias();
        $fieldAlias = $queryConverter->fieldToAlias('childrenCount');
        $sql = $this->getEntityManager()->getRepository('Category')->getChildrenCountSql($tableAlias);

        $qb->add('select', ["($sql) as $fieldAlias"], true);
        $qb->setParameter('false', false, Mapper::getParameterType(false));
    }

    public function applyAdditional(array &$result, array $params): void
    {
        parent::applyAdditional($result, $params);

        $result['callbacks'][] = [$this, 'addChildrenCount'];
    }

    protected function boolFilterNotParents(&$result): void
    {
        $notParents = (string)$this->getSelectCondition('notParents');
        if (empty($notParents)) {
            return;
        }

        $category = $this->getEntityManager()->getRepository('Category')->get($notParents);
        if (!empty($category)) {
            $result['whereClause'][] = [
                'id!=' => array_merge($category->getParentsIds(), [$category->get('id')])
            ];
        }
    }

    protected function boolFilterNotChildren(&$result): void
    {
        $notChildren = (string)$this->getSelectCondition('notChildren');
        if (empty($notChildren)) {
            return;
        }

        $repository = $this->getEntityManager()->getRepository('Category');
        $category = $repository->get($notChildren);

        if (!empty($category)) {
            $result['whereClause'][] = [
                'id!=' => array_merge($repository->getChildrenRecursivelyArray($category->get('id')), [$category->get('id')])
            ];
        }
    }

    /**
     * @param array $result
     */
    protected function boolFilterOnlyRootCategory(array &$result)
    {
        if ($this->hasBoolFilter('onlyRootCategory')) {
            $repository = $this->getEntityManager()->getRepository('Category');

            if ($repository->isMultiParents()) {
                $result['whereClause'][] = ['id!=' => $repository->getIdsWithParent()];
            } else {
                $result['whereClause'][] = ['parentId' => null];
            }
        }
    }

    /**
     * @param array $result
     */
    protected function boolFilterOnlyLeafCategories(array &$result)
    {
        if (!$this->getConfig()->get('productCanLinkedWithNonLeafCategories', false)) {
            $parentIds = $this->getEntityManager()->getRepository('Category')->getIdsWithChildren();

            if (!empty($parentIds)) {
                $result['whereClause'][] = [
                    'id!=' => $parentIds
                ];
            }
        }
    }

    protected function boolFilterLinkedWithProduct(array &$result): void
    {
        if ($this->hasBoolFilter('linkedWithProduct')) {
            $list = $this
                ->getEntityManager()
                ->getRepository('Category')
                ->select(['id', 'routes'])
                ->join('products')
                ->find()
                ->toArray();

            if ($list) {
                $ids = [];

                foreach ($list as $category) {
                    $ids[] = $category['id'];
                    if (empty($category['routes'])) {
                        continue;
                    }

                    $parentCategoriesIds = [];
                    foreach ($category['routes'] as $route) {
                        $parentCategoriesIds = array_merge($parentCategoriesIds, explode("|", trim($route, "|")));
                    }
                    $ids = array_merge($ids, $parentCategoriesIds);
                }

                $result['whereClause']['id'] = array_unique($ids);
            } else {
                $result['whereClause']['id'] = null;
            }
        }
    }
}
