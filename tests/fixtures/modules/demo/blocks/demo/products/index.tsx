import { BlockImage } from '@/lib/block-image';
import { measure } from '@/lib/measure';

type Props = {
    category: string;
    data: { products: { name: string; image: string }[] };
};

export default function Products({ category, data }: Props) {
    return (
        <section aria-label={category}>
            {data.products.map(({ name, image }) => (
                <div key={name}>
                    <BlockImage src={image} alt="" />
                    <button
                        type="button"
                        onClick={() =>
                            measure('cart_add', {
                                sku: 'CHAIR-1',
                                quantity: 1,
                                value: 12900,
                                currency: 'EUR',
                            })
                        }
                    >
                        {name}
                    </button>
                </div>
            ))}
        </section>
    );
}
