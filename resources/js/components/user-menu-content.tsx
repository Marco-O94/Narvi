import { Link, router, usePage } from '@inertiajs/react';
import { Languages, LogOut, SunMoon, UserRound } from 'lucide-react';
import AppearanceController from '@/actions/App/Http/Controllers/Settings/AppearanceController';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuRadioGroup,
    DropdownMenuRadioItem,
    DropdownMenuSeparator,
    DropdownMenuSub,
    DropdownMenuSubContent,
    DropdownMenuSubTrigger,
} from '@/components/ui/dropdown-menu';
import { useMobileNavigation } from '@/hooks/use-mobile-navigation';
import { t } from '@/lib/t';
import { logout } from '@/routes';
import { edit as editAppearance } from '@/routes/appearance';
import { edit } from '@/routes/profile';
import type { User } from '@/types';

type Props = {
    user: User;
};

export function UserMenuContent({ user }: Props) {
    const cleanup = useMobileNavigation();
    const { panelLanguages = {} } = usePage().props;

    const handleLogout = () => {
        cleanup();
        router.flushAll();
    };

    return (
        <>
            <DropdownMenuLabel className="truncate text-xs font-normal text-muted-foreground">
                {user.email}
            </DropdownMenuLabel>
            <DropdownMenuSeparator />
            <DropdownMenuGroup>
                <DropdownMenuItem asChild>
                    <Link
                        className="block w-full cursor-pointer"
                        href={edit()}
                        prefetch
                        onClick={cleanup}
                    >
                        <UserRound />
                        {t('Your account')}
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuItem asChild>
                    <Link
                        className="block w-full cursor-pointer"
                        href={editAppearance()}
                        prefetch
                        onClick={cleanup}
                    >
                        <SunMoon />
                        {t('Appearance')}
                    </Link>
                </DropdownMenuItem>
                <DropdownMenuSub>
                    <DropdownMenuSubTrigger className="gap-2 max-md:min-h-10 [&_svg:not([class*='size-'])]:size-4 [&_svg:not([class*='text-'])]:text-muted-foreground">
                        <Languages />
                        {t('Language')}
                    </DropdownMenuSubTrigger>
                    <DropdownMenuSubContent>
                        {/* The server answers with a full load: the words of the panel are loaded once. */}
                        <DropdownMenuRadioGroup
                            value={user.language ?? ''}
                            onValueChange={(language) =>
                                router.put(AppearanceController.update.url(), {
                                    language: language || null,
                                })
                            }
                        >
                            {Object.entries({
                                '': t('Browser language'),
                                ...panelLanguages,
                            }).map(([tag, name]) => (
                                <DropdownMenuRadioItem
                                    key={tag}
                                    value={tag}
                                    lang={tag || undefined}
                                >
                                    {name}
                                </DropdownMenuRadioItem>
                            ))}
                        </DropdownMenuRadioGroup>
                    </DropdownMenuSubContent>
                </DropdownMenuSub>
            </DropdownMenuGroup>
            <DropdownMenuSeparator />
            <DropdownMenuItem asChild>
                <Link
                    className="block w-full cursor-pointer"
                    href={logout()}
                    as="button"
                    onClick={handleLogout}
                    data-test="logout-button"
                >
                    <LogOut />
                    {t('Log out')}
                </Link>
            </DropdownMenuItem>
        </>
    );
}
