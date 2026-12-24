import { ConsentButton } from '@/lib/consent';

type Props = { data: { label: string } };

export default function Choices({ data }: Props) {
    return (
        <ConsentButton className="inline-flex min-h-11 cursor-pointer items-center text-start text-sm underline underline-offset-4 focus-visible:outline-2 focus-visible:outline-current">
            {data.label}
        </ConsentButton>
    );
}
