/**
 * AtroCore Software
 *
 * This source file is available under GNU General Public License version 3 (GPLv3).
 * Full copyright and license information is available in LICENSE.txt, located in the root directory.
 *
 * @copyright  Copyright (c) AtroCore GmbH (https://www.atrocore.com)
 * @license    GPLv3 (https://www.gnu.org/licenses/)
 */

Espo.define('pim:views/product/record/panels/children', 'views/record/panels/relationship',
    Dep => Dep.extend({

        rowActionsView: 'pim:views/product/record/row-actions/relationship-children',

        actionSetAsMainVariant(data) {
            this.notify('Saving...');
            const request = this.getMetadata().get(['scopes', this.model.urlRoot, 'multiParents'])
                ? this.ajaxPutRequest(`${this.model.urlRoot}Hierarchy/${data.id}`, {mainChild: true})
                : this.ajaxPatchRequest(`${this.model.urlRoot}/${data.id}`, {mainChild: true});

            request.done(() => {
                this.notify('Updated', 'success');
                this.actionRefresh();
            });
        }
    })
);
