/**
 * Line icons for the TryOn categories (24×24, stroke = currentColor).
 */
const PATHS = {
	clothes: 'M8 3l-5 3 2 4 2-1v12h10V9l2 1 2-4-5-3c-.5 1.7-2 3-4 3S8.5 4.7 8 3z',
	eyewear: 'M2 12h2m16 0h2M7 15a3 3 0 100-6 3 3 0 000 6zm10 0a3 3 0 100-6 3 3 0 000 6zm-7-3h4',
	jewelry: 'M6 4h12l3 5-9 11L3 9zM3 9h18M9 4l3 5 3-5M12 9v11',
	watch: 'M9 3h6l1 4H8zM8 17l1 4h6l1-4M12 9v3l2 1M12 18a6 6 0 100-12 6 6 0 000 12z',
	shoes: 'M3 16V9l5 1 3 3 6 1c2.5.4 4 1.6 4 3v1H3zM3 19h18',
	bag: 'M5 8h14l-1 13H6zM9 8V6a3 3 0 016 0v2',
	luggage: 'M7 7h10a2 2 0 012 2v10a2 2 0 01-2 2H7a2 2 0 01-2-2V9a2 2 0 012-2zM10 7V4h4v3M9 11v6m6-6v6',
};

export default function CategoryIcon( { category, size = 22 } ) {
	return (
		<svg aria-hidden="true" focusable="false" width={ size } height={ size } viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round">
			<path d={ PATHS[ category ] || PATHS.clothes } />
		</svg>
	);
}
