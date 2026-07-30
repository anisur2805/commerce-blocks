import { registerBlockType } from '@wordpress/blocks';
import './style.scss';
import './editor.scss';
import Edit from './edit';
import Save from './save';

registerBlockType('commerce-blocks/product-grid', {
    edit: Edit,
    save: Save,
});
