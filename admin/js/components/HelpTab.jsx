import { useState } from 'react';
import { Copy, Check } from 'lucide-react';

// Help (v3): one document column. Each section has a heading (20px), one short paragraph (16px)
// and links (14px). Copy and link targets are placeholders until the copy review (spec note 13).
function getSections( admin ) {
	const docs = admin.docs_url || 'https://giftflow-doc.beplus-agency.cloud/';
	const support =
		admin.support_url || 'https://giftflow.beplus-agency.cloud/contact';
	const changelog =
		admin.changelog_url ||
		'https://wordpress.org/plugins/giftflow/#developers';

	return [
		{
			id: 'getting-started',
			title: 'Getting started',
			text: 'Connect a payment gateway, then run one test donation before you go live.',
			links: [
				{
					label: 'Set up a payment gateway',
					url: `${ docs }hooks-and-filters/payment-hooks-filters`,
					note: 'Read the steps for Stripe or PayPal, then check the test donation.',
				},
			],
		},
		{
			id: 'currency',
			title: 'Currency',
			text: 'Each campaign has one currency. Donations keep the currency they were made in.',
			links: [ { label: 'Currency rules explained', url: docs } ],
		},
		{
			id: 'campaign-tracking',
			title: 'Campaign tracking',
			text: 'Choose up to six campaigns to follow on the overview. The choice is saved to your account.',
			links: [
				{
					label: 'Managing tracked campaigns',
					url: `${ docs }usage/guide-first-campaign`,
				},
			],
		},
		{
			id: 'troubleshooting',
			title: 'Troubleshooting',
			text: 'If a donation stays Pending, check the webhook and the gateway dashboard first.',
			links: [
				{ label: 'Contact support', url: support },
				{ label: 'View the changelog', url: changelog },
			],
		},
	];
}

const HelpTab = ( { query = '' } ) => {
	const admin = window.giftflow_admin || {};
	const sections = getSections( admin );
	const needle = query.trim().toLowerCase();
	const visible = needle
		? sections.filter( ( section ) =>
				[
					section.title,
					section.text,
					...section.links.map(
						( link ) => `${ link.label } ${ link.note || '' }`
					),
				]
					.join( ' ' )
					.toLowerCase()
					.includes( needle )
		  )
		: sections;

	return (
		<div className="giftflow-help">
			<p className="screen-reader-text" aria-live="polite">
				{ needle
					? `${
							visible.length
					  } help sections match “${ query.trim() }”.`
					: '' }
			</p>

			{ visible.length === 0 && (
				<p className="giftflow-help__none">
					{ `No help sections match “${ query.trim() }”. ` }
					<a
						href={
							admin.docs_url ||
							'https://giftflow-doc.beplus-agency.cloud/'
						}
						target="_blank"
						rel="noopener noreferrer"
					>
						Search the docs site
					</a>
				</p>
			) }

			{ visible.map( ( section ) => (
				<section
					key={ section.id }
					className="giftflow-help__section"
					aria-labelledby={ `giftflow-help-${ section.id }` }
				>
					<h3
						id={ `giftflow-help-${ section.id }` }
						className="giftflow-help__heading"
					>
						{ section.title }
					</h3>
					<p className="giftflow-help__lead">{ section.text }</p>
					<ul className="giftflow-help__links">
						{ section.links.map( ( link ) => (
							<li key={ link.label }>
								<a
									href={ link.url }
									target="_blank"
									rel="noopener noreferrer"
								>
									{ `${ link.label } →` }
									<span className="screen-reader-text">
										{ ' (opens in a new tab)' }
									</span>
								</a>
								{ link.note && (
									<span className="description giftflow-help__note">
										{ link.note }
									</span>
								) }
							</li>
						) ) }
					</ul>
				</section>
			) ) }

			<SystemInfo lines={ admin.system_info || [] } />
		</div>
	);
};

// System info as a plain block (no card): one line, and a link-style copy button.
function SystemInfo( { lines } ) {
	const [ copied, setCopied ] = useState( false );
	const list = Array.isArray( lines ) ? lines : [];
	const summary = list
		.map( ( line ) => `${ line.label } ${ line.value }` )
		.join( ' · ' );

	const copy = async () => {
		const text = list
			.map( ( line ) => `${ line.label }: ${ line.value }` )
			.join( '\n' );
		try {
			await window.navigator.clipboard.writeText( text );
		} catch {
			// Older browsers or a non-secure origin: fall back to a hidden textarea.
			const area = window.document.createElement( 'textarea' );
			area.value = text;
			area.setAttribute( 'readonly', '' );
			area.style.position = 'absolute';
			area.style.left = '-9999px';
			window.document.body.appendChild( area );
			area.select();
			window.document.execCommand( 'copy' );
			area.remove();
		}
		setCopied( true );
		window.setTimeout( () => setCopied( false ), 2000 );
	};

	return (
		<section className="giftflow-help__system" aria-label="System info">
			<p className="giftflow-help__system-summary">
				{ summary || 'System info is not available on this screen.' }
			</p>
			<button
				type="button"
				className="giftflow-btn giftflow-btn--link"
				onClick={ copy }
				disabled={ list.length === 0 }
			>
				{ copied ? (
					<Check size={ 14 } aria-hidden="true" />
				) : (
					<Copy size={ 14 } aria-hidden="true" />
				) }
				{ copied ? 'Copied' : 'Copy system info' }
			</button>
			<span className="screen-reader-text" aria-live="polite">
				{ copied ? 'System info copied to the clipboard.' : '' }
			</span>
		</section>
	);
}

export default HelpTab;
