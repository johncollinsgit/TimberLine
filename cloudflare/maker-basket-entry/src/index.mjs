import mark from '../../../public/images/marketplace/basket/basket.svg';
import { handle } from './entry.mjs';

export default {
    fetch(request) {
        return handle(request, mark);
    },
};
