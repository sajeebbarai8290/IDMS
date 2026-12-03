<?xml version="1.0" encoding="UTF-8"?>
<StyledLayerDescriptor version="1.0.0"
    xmlns="http://www.opengis.net/sld"
    xmlns:ogc="http://www.opengis.net/ogc">
  <NamedLayer>
    <Name>idms_geofence_polygon</Name>
    <UserStyle>
      <Title>IDMS Geo-Fences &amp; Evacuation Perimeters</Title>
      <FeatureTypeStyle>
        <Rule>
          <Name>ActiveGeofence</Name>
          <PolygonSymbolizer>
            <Fill>
              <CssParameter name="fill">#b91c1c</CssParameter>
              <CssParameter name="fill-opacity">0.15</CssParameter>
            </Fill>
            <Stroke>
              <CssParameter name="stroke">#b91c1c</CssParameter>
              <CssParameter name="stroke-width">2.5</CssParameter>
              <CssParameter name="stroke-dasharray">6 4</CssParameter>
            </Stroke>
          </PolygonSymbolizer>
        </Rule>
      </FeatureTypeStyle>
    </UserStyle>
  </NamedLayer>
</StyledLayerDescriptor>
