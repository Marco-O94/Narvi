const spacings = {
    sm: 'my-1',
    md: 'my-4',
    lg: 'my-10',
};

type Props = {
    spacing?: keyof typeof spacings;
};

export default function Divider({ spacing = 'md' }: Props) {
    return <hr className={`border-current/20 ${spacings[spacing]}`} />;
}
