import tent from '../../../public/images/marketplace/tent/mark.svg';
import basket from '../../../public/images/marketplace/basket/basket.svg';
import { handle } from './entry.mjs';

export default {
    fetch(request, env) {
        return handle(request, env.PROFILE === 'basket' ? basket : tent, env.PROFILE);
    },
};
