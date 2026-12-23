// Overview KPIs. Total raised has one row per currency: amounts are never added across currencies.
// v3: every card has the same height and its caption sits at the bottom (no empty block).
export default function KpiRow( { basedata, loading } ) {
	if ( loading || ! basedata ) {
		return (
			<div className="giftflow-kpis" aria-busy="true">
				<div className="giftflow-kpis__card giftflow-kpis__card--raised skeleton" />
				<div className="giftflow-kpis__card skeleton" />
				<div className="giftflow-kpis__card skeleton" />
			</div>
		);
	}

	const totals = Array.isArray( basedata.totals_by_currency )
		? basedata.totals_by_currency
		: [];
	const ending = Number( basedata.campaigns_ending_month || 0 );

	return (
		<div className="giftflow-kpis">
			<section
				className="giftflow-kpis__card giftflow-kpis__card--raised"
				aria-labelledby="giftflow-kpi-raised"
			>
				<h3 id="giftflow-kpi-raised" className="giftflow-kpis__label">
					Total raised
				</h3>
				{ totals.length === 0 ? (
					<p className="giftflow-kpis__value __monospace">
						{ basedata.__total_raised }
					</p>
				) : (
					<ul className="giftflow-kpis__currency-list">
						{ totals.map( ( row ) => (
							<li
								key={ row.currency }
								className="giftflow-kpis__currency-row"
							>
								<span className="giftflow-kpis__currency-code">
									{ row.currency }
								</span>
								<span className="giftflow-kpis__currency-amount __monospace">
									{ row.__total }
								</span>
								<span className="giftflow-kpis__currency-count">
									{ `${ row.count } ${
										1 === Number( row.count )
											? 'donation'
											: 'donations'
									}` }
								</span>
							</li>
						) ) }
					</ul>
				) }
			</section>

			<section
				className="giftflow-kpis__card"
				aria-labelledby="giftflow-kpi-active"
			>
				<h3 id="giftflow-kpi-active" className="giftflow-kpis__label">
					Active campaigns
				</h3>
				<p className="giftflow-kpis__value">
					{ basedata.total_active_campaigns }
				</p>
				<p className="giftflow-kpis__sub">
					{ `${ ending } ${
						1 === ending ? 'ends' : 'end'
					} this month` }
				</p>
			</section>

			<section
				className="giftflow-kpis__card"
				aria-labelledby="giftflow-kpi-donors"
			>
				<h3 id="giftflow-kpi-donors" className="giftflow-kpis__label">
					Donors who gave
				</h3>
				<p className="giftflow-kpis__value">
					{ basedata.donors_who_gave }
				</p>
				<p className="giftflow-kpis__sub">
					Counted once across currencies
				</p>
			</section>
		</div>
	);
}
