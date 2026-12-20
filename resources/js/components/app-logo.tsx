export default function AppLogo() {
    return (
        <>
            <div className="flex aspect-square size-16 shrink-0 items-center justify-center overflow-hidden rounded-md group-data-[collapsible=icon]:size-8">
                <img
                    src="/logo.svg"
                    alt="Soli"
                    className="size-16 object-contain group-data-[collapsible=icon]:size-8"
                />
            </div>
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-tight font-semibold">
                    Soli Administratie
                </span>
            </div>
        </>
    );
}
