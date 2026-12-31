import { useState } from '@wordpress/element';
import { Card, CardBody, CardHeader, ExternalLink, SearchControl } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { useApp } from '../context';
import PageHeader from '../components/PageHeader';

function faq() {
	return [
		{
			id: 'start',
			title: __( 'Getting started', 'tryon-virtual-try-on' ),
			items: [
				[
					__( 'How do I turn on try-on for a product?', 'tryon-virtual-try-on' ),
					__( 'Open TryOn → Products and switch try-on on. The product is sent to TryOn with its images; its status turns Live within a couple of minutes, and from then the button shows on its page.', 'tryon-virtual-try-on' ),
				],
				[
					__( 'Can I switch on a whole category at once?', 'tryon-virtual-try-on' ),
					__( 'Yes. On the Products screen choose “Switch on for many” and tick the store categories, or tick none for every published product.', 'tryon-virtual-try-on' ),
				],
				[
					__( 'Do I need a developer?', 'tryon-virtual-try-on' ),
					__( 'No. The button is added to your product pages for you, on block themes and classic themes. Only page builders with a custom product template need the shortcode placed once.', 'tryon-virtual-try-on' ),
				],
				[
					__( 'What is the TryOn category for?', 'tryon-virtual-try-on' ),
					__( 'TryOn uses a different AI model for clothing, shoes, jewelry, eyewear, watches and bags. Set a main category in Settings, map store categories there, or set one product by product.', 'tryon-virtual-try-on' ),
				],
			],
		},
		{
			id: 'use',
			title: __( 'Getting shoppers to use it', 'tryon-virtual-try-on' ),
			items: [
				[
					__( 'Where should the button go?', 'tryon-virtual-try-on' ),
					__( 'Right under Add to cart, which is where it is placed by default. That is where shoppers look, and on mobile it keeps the button near the top of the page.', 'tryon-virtual-try-on' ),
				],
				[
					__( 'What should the button say?', 'tryon-virtual-try-on' ),
					__( 'Something short and clear, like “Try it on” or “See it on you”. Change it in Settings → Try-on button.', 'tryon-virtual-try-on' ),
				],
				[
					__( 'Which products should I start with?', 'tryon-virtual-try-on' ),
					__( 'Your best sellers and most visited products. They get the most try-ons and show you soonest whether it helps.', 'tryon-virtual-try-on' ),
				],
				[
					__( 'Which photos work best?', 'tryon-virtual-try-on' ),
					__( 'A clear photo of the product on its own, evenly lit, on a plain background. TryOn uses the featured image first, then up to three gallery images.', 'tryon-virtual-try-on' ),
				],
			],
		},
		{
			id: 'plan',
			title: __( 'Plan and usage', 'tryon-virtual-try-on' ),
			items: [
				[
					__( 'What counts toward my plan?', 'tryon-virtual-try-on' ),
					__( 'Each time a shopper opens try-on, and each AI try-on image they create. TryOn → Plan shows this month’s numbers.', 'tryon-virtual-try-on' ),
				],
				[
					__( 'What happens when I reach my monthly limit?', 'tryon-virtual-try-on' ),
					__( 'Shoppers cannot create new try-ons until next month, or until you move to a larger plan from TryOn → Plan.', 'tryon-virtual-try-on' ),
				],
				[
					__( 'Where do I see how try-on performs?', 'tryon-virtual-try-on' ),
					__( 'In your TryOn account’s analytics: opens, try-ons and the products shoppers try most.', 'tryon-virtual-try-on' ),
				],
			],
		},
		{
			id: 'trouble',
			title: __( 'Troubleshooting and privacy', 'tryon-virtual-try-on' ),
			items: [
				[
					__( 'The button does not show on my product page', 'tryon-virtual-try-on' ),
					__( 'Check that the product is Live on the Products screen, then clear your page cache. On a block theme, check the TryOn Button block is still in the product template. With a page builder, add the [tryon_virtual_button] shortcode to the product template.', 'tryon-virtual-try-on' ),
				],
				[
					__( 'A product stays on “Preparing”', 'tryon-virtual-try-on' ),
					__( 'Preparing usually takes a minute or two. Press Refresh on the Dashboard. If it stays longer than an hour, switch try-on off and on again for that product, or write to us.', 'tryon-virtual-try-on' ),
				],
				[
					__( 'Does it slow down my store?', 'tryon-virtual-try-on' ),
					__( 'No. Product pages never wait for TryOn: whether a product has try-on is stored in your site, and TryOn’s script loads deferred, only on product pages with try-on.', 'tryon-virtual-try-on' ),
				],
				[
					__( 'What happens to shoppers’ photos?', 'tryon-virtual-try-on' ),
					__( 'A shopper’s photo goes from their browser to TryOn to create their try-on image. Nothing is stored in your WordPress site. Suggested text for your privacy policy is in Settings → Privacy.', 'tryon-virtual-try-on' ),
				],
			],
		},
	];
}

/**
 * Help: answers for WooCommerce merchants, and how to reach us.
 */
export default function Help() {
	const { state } = useApp();
	const [ search, setSearch ] = useState( '' );
	const needle = search.trim().toLowerCase();
	const groups = faq()
		.map( ( g ) => ( {
			...g,
			items: g.items.filter( ( [ q, a ] ) => ! needle || q.toLowerCase().includes( needle ) || a.toLowerCase().includes( needle ) ),
		} ) )
		.filter( ( g ) => g.items.length );

	return (
		<>
			<PageHeader title={ __( 'Help', 'tryon-virtual-try-on' ) } subtitle={ __( 'Answers to common questions, and how to reach us.', 'tryon-virtual-try-on' ) } />
			<div className="tryon-virtual-help">
				<div className="tryon-virtual-help__faq">
					<SearchControl __nextHasNoMarginBottom value={ search } onChange={ setSearch } placeholder={ __( 'Search the help', 'tryon-virtual-try-on' ) } />
					{ groups.length === 0 && <p>{ __( 'No answers match. Write to us below.', 'tryon-virtual-try-on' ) }</p> }
					{ groups.map( ( group ) => (
						<section key={ group.id } className="tryon-virtual-faq-group">
							<h2>{ group.title }</h2>
							{ group.items.map( ( [ q, a ] ) => (
								<details key={ q } className="tryon-virtual-faq" open={ !! needle }>
									<summary>{ q }</summary>
									<p>{ a }</p>
								</details>
							) ) }
						</section>
					) ) }
				</div>
				<div className="tryon-virtual-help__side">
					<Card>
						<CardHeader>
							<h2 className="tryon-virtual-card-title">{ __( 'Contact us', 'tryon-virtual-try-on' ) }</h2>
						</CardHeader>
						<CardBody>
							<p>{ __( 'Questions, setup help or feedback: a person from the TryOn team answers.', 'tryon-virtual-try-on' ) }</p>
							<p>
								<a href={ state.links.support }>hello@tryonvirtual.com</a>
							</p>
							<p>
								<ExternalLink href={ state.links.docs }>{ __( 'Documentation', 'tryon-virtual-try-on' ) }</ExternalLink>
							</p>
						</CardBody>
					</Card>
				</div>
			</div>
		</>
	);
}
